<?php

namespace App\Services;

use App\Models\AddOn;
use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use Illuminate\Support\Collection;

/**
 * Priprema jelovnik jednog lokala za stranicu za poručivanje:
 * samo dostupni proizvodi lokala, grupisani po kategorijama, sa cenama iz PriceService.
 */
class MenuService
{
    public function __construct(private PriceService $priceService) {}

    /** Slug virtuelne sekcije sa najprodavanijim jelima (nije kategorija u bazi). */
    public const BESTSELLERS_SLUG = 'najprodavanija';

    /**
     * Sekcije jelovnika: kategorija akcija na vrhu, zatim "Najprodavanija jela",
     * pa ostale kategorije po categories.sort_order. Samo dostupni proizvodi lokala iz aktivnih kategorija.
     *
     * @return Collection<int, array{
     *     id: int,
     *     name: string,
     *     slug: string,
     *     sort_order: int,
     *     products: list<array<string, mixed>>
     * }>
     */
    public function categoriesFor(Restaurant $restaurant, string $orderType): Collection
    {
        $products = $restaurant->products()
            ->with(['category.addOns', 'addOns'])
            ->wherePivot('is_available', true)
            ->orderBy('products.id')
            ->get()
            // Neaktivne kategorije (i njihovi proizvodi) se ne prikazuju na jelovniku
            ->filter(fn (Product $product) => $product->category !== null && $product->category->is_active)
            ->values();

        $categories = $products
            ->groupBy('category_id')
            ->map(function (Collection $categoryProducts) use ($restaurant, $orderType) {
                /** @var Category $category */
                $category = $categoryProducts->first()->category;

                return [
                    'id' => (int) $category->id,
                    'name' => (string) $category->name,
                    'slug' => (string) $category->slug,
                    'sort_order' => (int) $category->sort_order,
                    'products' => $categoryProducts
                        ->map(fn (Product $product) => $this->productData($product, $restaurant, $orderType))
                        ->values()
                        ->all(),
                ];
            })
            // Redosled koji editor podesi u adminu (categories.sort_order), pa ID
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->values();

        // Akcije uvek na vrhu, odmah ispod njih najprodavanija jela
        $promotionsSlug = (string) config('ordering.promotions_category_slug', 'akcije');
        [$promotions, $rest] = $categories->partition(fn (array $category) => $category['slug'] === $promotionsSlug);

        $bestsellers = $this->bestsellers($products)
            ->map(fn (Product $product) => $this->productData($product, $restaurant, $orderType))
            ->values()
            ->all();

        $bestsellerSection = $bestsellers === [] ? [] : [[
            'id' => 0,
            'name' => 'Najprodavanija jela',
            'slug' => self::BESTSELLERS_SLUG,
            'sort_order' => 0,
            'products' => $bestsellers,
        ]];

        return $promotions->values()
            ->concat($bestsellerSection)
            ->concat($rest->values())
            ->values();
    }

    /**
     * Najprodavanija jela iz config/ordering.php (po nazivu, u zadatom redosledu) među datim proizvodima.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    public function bestsellers(Collection $products): Collection
    {
        $byName = $products->keyBy(fn (Product $product) => Product::normalizeName((string) $product->name));

        return collect(config('ordering.bestseller_products', []))
            ->map(fn (string $name) => $byName->get(Product::normalizeName($name)))
            ->filter()
            ->unique('id')
            ->values();
    }

    /**
     * Podaci jednog proizvoda za karticu i modal sa opcijama.
     *
     * @return array<string, mixed>
     */
    public function productData(Product $product, Restaurant $restaurant, string $orderType): array
    {
        $otherOrderType = $orderType === PriceService::ORDER_TYPE_TAKEAWAY
            ? PriceService::ORDER_TYPE_DELIVERY
            : PriceService::ORDER_TYPE_TAKEAWAY;

        $addOns = ($product->category?->addOns ?? collect())
            ->concat($product->addOns)
            ->unique('id')
            ->map(fn (AddOn $addOn) => [
                'id' => (int) $addOn->id,
                'name' => (string) $addOn->name,
                'price' => (float) $addOn->price,
            ])
            ->values()
            ->all();

        $hasOptions = (bool) ($product->has_size || $product->has_sos || $product->has_meat || $product->has_rice_option || $product->has_spice_level);

        return [
            'id' => (int) $product->id,
            'name' => (string) $product->name,
            'description' => (string) ($product->description ?? ''),
            'image_url' => $product->image_url,
            'base_price' => $this->priceService->basePrice($product, $restaurant->id, $orderType),
            'price' => $this->priceService->discountedPrice($product, $restaurant->id, $orderType),
            'discount_percent' => $this->priceService->discountPercent($product),
            'other_order_type' => $otherOrderType,
            'other_price' => $this->priceService->discountedPrice($product, $restaurant->id, $otherOrderType),
            'has_size' => (bool) $product->has_size,
            'has_sos' => (bool) $product->has_sos,
            'has_meat' => (bool) $product->has_meat,
            'has_rice' => (bool) $product->has_rice_option,
            'has_spice' => (bool) $product->has_spice_level,
            'spice_levels' => $product->spiceLevelOptions(),
            'addons' => $addOns,
            'needs_options' => $hasOptions || $addOns !== [],
        ];
    }
}
