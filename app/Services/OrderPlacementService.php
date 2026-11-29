<?php

namespace App\Services;

use App\Exceptions\OrderPlacementException;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use Illuminate\Support\Facades\DB;

/**
 * Jedino mesto gde se kreira porudžbina – koriste ga i stara forma (/checkout) i checkout na /pocetna (AJAX).
 *
 * Server iznova proverava sve: korpu, lokal (radno vreme + ručno zatvaranje), dostupnost proizvoda u lokalu,
 * dozvoljene dodatke, zonu i minimum dostave, a sve cene računa PriceService (cene iz browsera se ignorišu).
 */
class OrderPlacementService
{
    public function __construct(
        private PriceService $priceService,
        private GeocodingService $geocodingService,
        private RestaurantStatusService $restaurantStatusService,
        private DeliveryZoneService $deliveryZoneService,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $cart
     * @param  array{ime: string, telefon?: string|null, adresa?: string|null, napomena?: string|null}  $customer
     *
     * @throws OrderPlacementException
     */
    public function place(array $cart, array $customer, ?int $restaurantId, string $orderType, ?int $userId): Order
    {
        if ($cart === []) {
            throw new OrderPlacementException(['cart' => 'Korpa je prazna.']);
        }

        $restaurant = $restaurantId ? Restaurant::find($restaurantId) : null;

        if (! $restaurant) {
            throw new OrderPlacementException(['restaurant' => 'Izaberite lokal iz kog poručujete.']);
        }

        if (! $this->restaurantStatusService->isRestaurantOpen($restaurant)) {
            throw new OrderPlacementException(['restaurant' => '⏰ Restoran trenutno ne radi. Poručivanje je onemogućeno.']);
        }

        $summary = $this->priceService->cartSummary($cart, $restaurant->id, $orderType);

        $this->ensureProductsAreAvailable($cart, $summary['items'], $restaurant);
        $this->ensureSpiceLevelsAreChosen($summary['items']);

        $isDelivery = $orderType === PriceService::ORDER_TYPE_DELIVERY;
        $deliveryPrice = 0.0;
        $deliveryZone = null;

        if ($isDelivery) {
            $zone = $this->zoneFor((string) ($customer['adresa'] ?? ''), $restaurant);

            if ($summary['products_total'] < (float) $zone['minimum']) {
                throw new OrderPlacementException([
                    'minimum' => 'Minimalni iznos za zonu '.$zone['name'].' je '.$zone['minimum'].' RSD',
                ]);
            }

            // Cena dostave po lokalu (pravilo u config/ordering.php)
            $deliveryPrice = $this->priceService->deliveryPrice($restaurant->id, $zone);
            $deliveryZone = $zone['name'];
        }

        return DB::transaction(function () use ($summary, $customer, $restaurant, $orderType, $userId, $isDelivery, $deliveryPrice, $deliveryZone) {
            $order = Order::create([
                'user_id' => $userId,
                'restaurant_id' => $restaurant->id,
                'status' => 'primljena',
                'order_type' => $orderType,
                'total_price' => $summary['products_total'] + $deliveryPrice,
                'delivery_zone' => $deliveryZone,
                'delivery_price' => $deliveryPrice,
                'delivery_info' => [
                    'ime' => $customer['ime'],
                    'telefon' => $isDelivery ? ($customer['telefon'] ?? null) : null,
                    'adresa' => $isDelivery ? ($customer['adresa'] ?? null) : null,
                    'napomena' => $customer['napomena'] ?? null,
                ],
            ]);

            // Cena svake stavke se čuva u trenutku poručivanja (istorija se ne menja sa cenama).
            foreach ($summary['items'] as $item) {
                $breakdown = $item['breakdown'];

                // U porudžbinu idu samo dodaci koji su dozvoljeni za proizvod (i naplaćeni)
                $details = $item['details'];
                $details['addons'] = array_column($breakdown['addons'], 'id');

                $order->orderProducts()->create([
                    'product_id' => $breakdown['product_id'],
                    'quantity' => $breakdown['quantity'],
                    'details' => $details,
                    'unit_price' => $breakdown['unit_price'],
                    'line_total' => $breakdown['line_total'],
                    'price_breakdown' => $breakdown,
                ]);
            }

            return $order;
        });
    }

    /**
     * Svaki proizvod iz korpe mora da postoji i da bude dostupan u izabranom lokalu.
     *
     * @param  array<int, array<string, mixed>>  $cart
     * @param  array<int, array<string, mixed>>  $summaryItems
     *
     * @throws OrderPlacementException
     */
    private function ensureProductsAreAvailable(array $cart, array $summaryItems, Restaurant $restaurant): void
    {
        if (count($summaryItems) !== count($cart)) {
            throw new OrderPlacementException(['cart' => 'Neki proizvodi iz korpe više ne postoje. Uklonite ih iz korpe i pokušajte ponovo.']);
        }

        $productIds = collect($summaryItems)->map(fn (array $item) => $item['product']->id)->unique();

        $availableIds = RestaurantProductStatus::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereIn('product_id', $productIds)
            ->where('is_available', true)
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id);

        // Nedostupno: nije u ponudi lokala, isključeno u lokalu ili je kategorija neaktivna
        $unavailableNames = collect($summaryItems)
            ->map(fn (array $item) => $item['product'])
            ->reject(fn ($product) => $availableIds->contains((int) $product->id) && $product->category?->is_active)
            ->pluck('name')
            ->unique()
            ->values();

        if ($unavailableNames->isNotEmpty()) {
            throw new OrderPlacementException([
                'cart' => 'Trenutno nije dostupno u lokalu '.$restaurant->name.': '.$unavailableNames->implode(', ').'. Uklonite iz korpe i pokušajte ponovo.',
            ]);
        }
    }

    /**
     * Sečuan stavke moraju imati izabranu ljutinu iz ponuđenih vrednosti
     * (npr. korpa napravljena pre uvođenja ljutine ili ponovljena stara porudžbina).
     *
     * @param  array<int, array<string, mixed>>  $summaryItems
     *
     * @throws OrderPlacementException
     */
    private function ensureSpiceLevelsAreChosen(array $summaryItems): void
    {
        $levels = config('ordering.spice_levels', []);

        $missingNames = collect($summaryItems)
            ->filter(function (array $item) use ($levels) {
                $details = $item['details'] ?? [];

                return $item['product']->requiresSpiceLevel($details['sos'] ?? null)
                    && ! in_array($details['spice'] ?? null, $levels, true);
            })
            ->map(fn (array $item) => $item['product']->name)
            ->unique()
            ->values();

        if ($missingNames->isNotEmpty()) {
            throw new OrderPlacementException([
                'cart' => 'Izaberite ljutinu za: '.$missingNames->implode(', ').'. Izmenite stavku u korpi i pokušajte ponovo.',
            ]);
        }
    }

    /**
     * Zona dostave za adresu (geokodiranje ide kroz keš u GeocodingService).
     *
     * @return array{name: string, price: mixed, minimum: mixed}
     *
     * @throws OrderPlacementException
     */
    private function zoneFor(string $address, Restaurant $restaurant): array
    {
        if (trim($address) === '') {
            throw new OrderPlacementException(['adresa' => 'Adresa je obavezna za dostavu.']);
        }

        $coordinates = $this->geocodingService->coordinatesFor($address);

        if (! $coordinates) {
            throw new OrderPlacementException(['adresa' => 'Nije moguće odrediti lokaciju sa unete adrese.']);
        }

        $zone = $this->deliveryZoneService->getZoneForCoordinates($coordinates[0], $coordinates[1], $restaurant->id);

        if (! $zone) {
            throw new OrderPlacementException(['adresa' => 'Ne vršimo dostavu na ovu adresu.']);
        }

        return $zone;
    }
}
