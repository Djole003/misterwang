<?php

namespace App\Services;

use App\Models\AddOn;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use Illuminate\Support\Collection;

/**
 * Jedino mesto gde se računaju cene proizvoda, korpe i dostave.
 *
 * Osnovne metode primaju sve ulaze eksplicitno (lokal, tip porudžbine, detalji)
 * i ne čitaju sesiju. Samo pomoćne metode "current*" čitaju sesiju i postoje
 * isključivo radi view-ova i accessora na modelu Product.
 */
class PriceService
{
    public const ORDER_TYPE_DELIVERY = 'delivery';

    public const ORDER_TYPE_TAKEAWAY = 'takeaway';

    /**
     * Keš lokalnih cena po lokalu: [restaurantId => [productId => ['delivery' => ?float, 'takeaway' => ?float]]].
     *
     * @var array<int, array<int, array{delivery: float|null, takeaway: float|null}>>
     */
    private array $localPrices = [];

    /**
     * Keš dozvoljenih dodataka po proizvodu.
     *
     * @var array<int, Collection<int, AddOn>>
     */
    private array $allowedAddOns = [];

    /**
     * Osnovna (nesnižena) cena: lokalna cena lokala ako postoji i nije NULL,
     * u suprotnom opšta cena proizvoda za dati tip porudžbine.
     */
    public function basePrice(Product $product, ?int $restaurantId, string $orderType): float
    {
        $column = $orderType === self::ORDER_TYPE_TAKEAWAY ? 'takeaway' : 'delivery';

        $localPrice = $this->localPrice($product, $restaurantId, $column);

        if ($localPrice !== null) {
            return $localPrice;
        }

        return (float) ($column === 'takeaway' ? $product->price_takeaway : $product->price_delivery);
    }

    /**
     * Procenat popusta za proizvod (0 za kategorije izuzete od popusta).
     */
    public function discountPercent(Product $product): int
    {
        $excludedSlugs = config('ordering.discount_excluded_category_slugs', []);

        if ($product->category && in_array($product->category->slug, $excludedSlugs, true)) {
            return 0;
        }

        return (int) config('ordering.discount_percent', 0);
    }

    /**
     * Primenjuje popust i zaokružuje na ceo dinar (isto kao ranije: round posle popusta).
     */
    public function applyDiscount(float $basePrice, int $discountPercent): float
    {
        if ($discountPercent <= 0) {
            return $basePrice;
        }

        return round($basePrice * ((100 - $discountPercent) / 100));
    }

    /**
     * Snižena cena jednog komada bez veličine i dodataka (cena prikazana na jelovniku).
     */
    public function discountedPrice(Product $product, ?int $restaurantId, string $orderType): float
    {
        return $this->applyDiscount(
            $this->basePrice($product, $restaurantId, $orderType),
            $this->discountPercent($product)
        );
    }

    /**
     * Doplata za veliku porciju na osnovu detalja stavke.
     *
     * @param  array<string, mixed>  $details
     */
    public function sizeSurcharge(array $details): float
    {
        if (($details['size'] ?? null) === config('ordering.large_portion_value', 'velika')) {
            return (float) config('ordering.large_portion_surcharge', 0);
        }

        return 0.0;
    }

    /**
     * Dodaci iz detalja stavke koji postoje i dozvoljeni su za proizvod
     * (dodaci kategorije + dodaci samog proizvoda).
     *
     * @param  array<string, mixed>  $details
     * @return Collection<int, AddOn>
     */
    public function selectedAddOns(Product $product, array $details): Collection
    {
        $requestedIds = collect($details['addons'] ?? [])
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique();

        if ($requestedIds->isEmpty()) {
            return collect();
        }

        $allowed = $this->allowedAddOns($product);

        return $requestedIds
            ->map(fn (int $id) => $allowed->get($id))
            ->filter()
            ->values();
    }

    /**
     * Cena jednog komada: snižena cena + doplata za veličinu + dodaci.
     *
     * @param  array<string, mixed>  $details
     */
    public function unitPrice(Product $product, ?int $restaurantId, string $orderType, array $details = []): float
    {
        return $this->itemBreakdown($product, $restaurantId, $orderType, $details, 1)['unit_price'];
    }

    /**
     * Ukupna cena stavke (cena komada × količina).
     *
     * @param  array<string, mixed>  $details
     */
    public function lineTotal(Product $product, ?int $restaurantId, string $orderType, array $details, int $quantity): float
    {
        return $this->itemBreakdown($product, $restaurantId, $orderType, $details, $quantity)['line_total'];
    }

    /**
     * Kompletan obračun jedne stavke. Ovaj niz se čuva i u order_product.price_breakdown.
     *
     * @param  array<string, mixed>  $details
     * @return array{
     *     product_id: int,
     *     product_name: string,
     *     order_type: string,
     *     quantity: int,
     *     base_price: float,
     *     discount_percent: int,
     *     discounted_price: float,
     *     size_surcharge: float,
     *     addons: list<array{id: int, name: string, price: float}>,
     *     addons_total: float,
     *     unit_price: float,
     *     line_total: float
     * }
     */
    public function itemBreakdown(Product $product, ?int $restaurantId, string $orderType, array $details, int $quantity): array
    {
        $basePrice = $this->basePrice($product, $restaurantId, $orderType);
        $discountPercent = $this->discountPercent($product);
        $discountedPrice = $this->applyDiscount($basePrice, $discountPercent);
        $sizeSurcharge = $this->sizeSurcharge($details);

        $addOns = $this->selectedAddOns($product, $details)
            ->map(fn (AddOn $addOn) => [
                'id' => (int) $addOn->id,
                'name' => (string) $addOn->name,
                'price' => (float) $addOn->price,
            ])
            ->values()
            ->all();

        $addOnsTotal = (float) array_sum(array_column($addOns, 'price'));
        $unitPrice = $discountedPrice + $sizeSurcharge + $addOnsTotal;

        return [
            'product_id' => (int) $product->id,
            'product_name' => (string) $product->name,
            'order_type' => $orderType,
            'quantity' => $quantity,
            'base_price' => $basePrice,
            'discount_percent' => $discountPercent,
            'discounted_price' => $discountedPrice,
            'size_surcharge' => $sizeSurcharge,
            'addons' => $addOns,
            'addons_total' => $addOnsTotal,
            'unit_price' => $unitPrice,
            'line_total' => $unitPrice * $quantity,
        ];
    }

    /**
     * Obračun cele korpe. Ključevi stavki su originalni indeksi u korpi
     * (potrebni za uklanjanje stavke). Stavke čiji proizvod više ne postoji se preskaču.
     *
     * @param  array<int, array{product_id: int|string, quantity: int|string, details?: array<string, mixed>|null}>  $cart
     * @return array{
     *     items: array<int, array{product: Product, details: array<string, mixed>, breakdown: array<string, mixed>}>,
     *     products_total: float,
     *     discount_total: float
     * }
     */
    public function cartSummary(array $cart, ?int $restaurantId, string $orderType): array
    {
        $products = Product::with(['category.addOns', 'addOns'])
            ->whereIn('id', collect($cart)->pluck('product_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        $items = [];
        $productsTotal = 0.0;
        $discountTotal = 0.0;

        foreach ($cart as $index => $cartItem) {
            $product = $products->get((int) ($cartItem['product_id'] ?? 0));

            if (! $product) {
                continue;
            }

            $details = is_array($cartItem['details'] ?? null) ? $cartItem['details'] : [];
            $quantity = max(1, (int) ($cartItem['quantity'] ?? 1));

            $breakdown = $this->itemBreakdown($product, $restaurantId, $orderType, $details, $quantity);

            $items[$index] = [
                'product' => $product,
                'details' => $details,
                'breakdown' => $breakdown,
            ];

            $productsTotal += $breakdown['line_total'];
            $discountTotal += ($breakdown['base_price'] - $breakdown['discounted_price']) * $quantity;
        }

        return [
            'items' => $items,
            'products_total' => $productsTotal,
            'discount_total' => $discountTotal,
        ];
    }

    /**
     * Cena dostave za lokal i pronađenu zonu.
     * Cenu zone naplaćuju samo lokali kojima je u adminu uključeno "Naplaćuje dostavu"
     * (restaurants.charges_delivery). Ostali lokali imaju besplatnu dostavu, a minimum zone i dalje važi.
     *
     * @param  array{name?: string, price?: float|int|string|null, minimum?: float|int|string|null}|null  $zone
     */
    public function deliveryPrice(?int $restaurantId, ?array $zone): float
    {
        if ($zone === null || $restaurantId === null) {
            return 0.0;
        }

        $chargesDelivery = (bool) Restaurant::whereKey($restaurantId)->value('charges_delivery');

        if (! $chargesDelivery) {
            return 0.0;
        }

        return (float) ($zone['price'] ?? 0);
    }

    /**
     * Lokal izabran u sesiji (pomoćna metoda za view-ove).
     */
    public function currentRestaurantId(): ?int
    {
        $restaurantId = session('restaurant_id');

        return $restaurantId ? (int) $restaurantId : null;
    }

    /**
     * Tip porudžbine iz sesije (pomoćna metoda za view-ove).
     */
    public function currentOrderType(): string
    {
        return session('order_type', self::ORDER_TYPE_DELIVERY) === self::ORDER_TYPE_TAKEAWAY
            ? self::ORDER_TYPE_TAKEAWAY
            : self::ORDER_TYPE_DELIVERY;
    }

    /**
     * Osnovna cena za lokal i tip porudžbine iz sesije.
     */
    public function currentBasePrice(Product $product): float
    {
        return $this->basePrice($product, $this->currentRestaurantId(), $this->currentOrderType());
    }

    /**
     * Snižena cena za lokal i tip porudžbine iz sesije.
     */
    public function currentDiscountedPrice(Product $product): float
    {
        return $this->discountedPrice($product, $this->currentRestaurantId(), $this->currentOrderType());
    }

    /**
     * Lokalna cena iz restaurant_product_status (NULL ako ne postoji).
     * Koristi pivot ako je proizvod učitan preko Restaurant->products za isti lokal.
     */
    private function localPrice(Product $product, ?int $restaurantId, string $column): ?float
    {
        if ($restaurantId === null) {
            return null;
        }

        $pivot = $product->pivot ?? null;

        if ($pivot && (int) ($pivot->restaurant_id ?? 0) === $restaurantId) {
            $value = $pivot->{'price_'.$column} ?? null;

            return $value !== null ? (float) $value : null;
        }

        if (! array_key_exists($restaurantId, $this->localPrices)) {
            $this->localPrices[$restaurantId] = RestaurantProductStatus::query()
                ->where('restaurant_id', $restaurantId)
                ->get(['product_id', 'price_delivery', 'price_takeaway'])
                ->mapWithKeys(fn (RestaurantProductStatus $status) => [
                    (int) $status->product_id => [
                        'delivery' => $status->price_delivery !== null ? (float) $status->price_delivery : null,
                        'takeaway' => $status->price_takeaway !== null ? (float) $status->price_takeaway : null,
                    ],
                ])
                ->all();
        }

        return $this->localPrices[$restaurantId][(int) $product->id][$column] ?? null;
    }

    /**
     * Dodaci dozvoljeni za proizvod: dodaci njegove kategorije i dodaci vezani direktno za proizvod.
     *
     * @return Collection<int, AddOn>
     */
    private function allowedAddOns(Product $product): Collection
    {
        if (! array_key_exists($product->id, $this->allowedAddOns)) {
            $categoryAddOns = $product->category?->addOns ?? collect();

            $this->allowedAddOns[$product->id] = $categoryAddOns
                ->concat($product->addOns)
                ->keyBy(fn (AddOn $addOn) => (int) $addOn->id);
        }

        return $this->allowedAddOns[$product->id];
    }
}
