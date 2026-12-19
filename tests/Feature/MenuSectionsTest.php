<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use App\Services\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Redosled sekcija na /pocetna: Akcije, Najprodavanija jela, Jela sa mesom, Jela bez mesa, Predjela, Salate, ostalo.
 */
class MenuSectionsTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private Restaurant $otherRestaurant;

    /** @var array<string, Category> */
    private array $categories = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $this->otherRestaurant = Restaurant::create(['name' => 'Vračar', 'slug' => 'vracar', 'is_active' => true]);

        // Namerno pomešan redosled kreiranja; akcije imaju veći sort_order, ali idu na vrh
        foreach ([
            ['Piće', 'pice', 100], ['Salate', 'salate', 50], ['Jela sa mesom', 'jela-sa-mesom', 20],
            ['Predjela', 'predjela', 40], ['Akcije', 'akcije', 999], ['Jela bez mesa', 'jela-bez-mesa', 30],
        ] as [$name, $slug, $sortOrder]) {
            $this->categories[$slug] = Category::create(['name' => $name, 'slug' => $slug, 'sort_order' => $sortOrder]);
        }
    }

    public function test_sections_follow_required_order_with_promotions_and_bestsellers_first(): void
    {
        $this->product('Susam piletina + Coca-Cola', 'akcije');
        $this->product('Hrskava piletina', 'jela-sa-mesom');
        $this->product('Mesano povrće', 'jela-bez-mesa');
        $this->product('Rolnice sa povrćem', 'predjela');
        $this->product('Salata sa algama', 'salate');
        $this->product('Voda', 'pice');

        $slugs = app(MenuService::class)->categoriesFor($this->restaurant, 'delivery')->pluck('slug')->all();

        $this->assertSame(['akcije', MenuService::BESTSELLERS_SLUG, 'jela-sa-mesom', 'jela-bez-mesa', 'predjela', 'salate', 'pice'], $slugs);
    }

    public function test_bestsellers_are_resolved_by_name_in_config_order_and_stay_in_their_category(): void
    {
        // Nazivi u bazi se razlikuju po velikim slovima i dijakritici od liste u config-u
        $mushrooms = $this->product('Meso sa sampinjonima', 'jela-sa-mesom');
        $kungPao = $this->product('Kung pao piletina', 'jela-sa-mesom');
        $royal = $this->product('Kraljevska Piletina', 'jela-sa-mesom');
        $crispy = $this->product('Hrskava piletina', 'jela-sa-mesom');
        $sichuan = $this->product('Meso u sečuan sosu', 'jela-sa-mesom');
        $this->product('Chow mein', 'jela-sa-mesom');

        $sections = app(MenuService::class)->categoriesFor($this->restaurant, 'delivery')->keyBy('slug');

        $this->assertSame(
            [$crispy->id, $kungPao->id, $royal->id, $sichuan->id, $mushrooms->id],
            array_column($sections[MenuService::BESTSELLERS_SLUG]['products'], 'id')
        );
        $this->assertSame('Najprodavanija jela', $sections[MenuService::BESTSELLERS_SLUG]['name']);

        // I dalje su u svojoj kategoriji
        $this->assertCount(6, $sections['jela-sa-mesom']['products']);
    }

    public function test_bestsellers_respect_local_availability_and_inactive_categories(): void
    {
        $this->product('Hrskava piletina', 'jela-sa-mesom');
        $this->product('Kung pao piletina', 'jela-sa-mesom', available: false);           // isključen u lokalu
        $this->product('Kraljevska piletina', 'jela-sa-mesom', restaurant: $this->otherRestaurant);   // samo u drugom lokalu

        $names = collect(app(MenuService::class)->categoriesFor($this->restaurant, 'delivery')
            ->firstWhere('slug', MenuService::BESTSELLERS_SLUG)['products'])->pluck('name')->all();

        $this->assertSame(['Hrskava piletina'], $names);

        // Neaktivna kategorija → nema ni najprodavanijih iz nje
        $this->categories['jela-sa-mesom']->update(['is_active' => false]);

        $slugs = app(MenuService::class)->categoriesFor($this->restaurant, 'delivery')->pluck('slug');
        $this->assertNotContains(MenuService::BESTSELLERS_SLUG, $slugs);
    }

    public function test_promotions_show_only_available_products_and_disappear_when_empty(): void
    {
        $this->product('Akcija dostupna', 'akcije');
        $this->product('Akcija isključena', 'akcije', available: false);
        $this->product('Mesano povrće', 'jela-bez-mesa');

        $sections = app(MenuService::class)->categoriesFor($this->restaurant, 'delivery');

        $this->assertSame('akcije', $sections->first()['slug']);
        $this->assertSame(['Akcija dostupna'], array_column($sections->first()['products'], 'name'));

        RestaurantProductStatus::query()->update(['is_available' => false]);
        $this->product('Mesano povrće 2', 'jela-bez-mesa');

        $this->assertSame(['jela-bez-mesa'], app(MenuService::class)->categoriesFor($this->restaurant, 'delivery')->pluck('slug')->all());
    }

    public function test_order_page_renders_sections_in_order(): void
    {
        $this->product('Susam piletina + Coca-Cola', 'akcije');
        $this->product('Hrskava piletina', 'jela-sa-mesom');
        $this->product('Mesano povrće', 'jela-bez-mesa');
        $this->product('Rolnice sa povrćem', 'predjela');
        $this->product('Salata sa algama', 'salate');

        $this->withSession(['restaurant_id' => $this->restaurant->id, 'order_type' => 'delivery'])
            ->get(route('index'))
            ->assertOk()
            ->assertSeeInOrder([
                'id="kategorija-akcije"',
                'id="kategorija-najprodavanija"',
                'id="kategorija-jela-sa-mesom"',
                'id="kategorija-jela-bez-mesa"',
                'id="kategorija-predjela"',
                'id="kategorija-salate"',
            ], false);
    }

    private function product(string $name, string $categorySlug, bool $available = true, ?Restaurant $restaurant = null): Product
    {
        $product = Product::create([
            'name' => $name, 'price_delivery' => 1000, 'price_takeaway' => 900,
            'category_id' => $this->categories[$categorySlug]->id,
        ]);

        RestaurantProductStatus::create([
            'restaurant_id' => ($restaurant ?? $this->restaurant)->id,
            'product_id' => $product->id,
            'is_available' => $available,
        ]);

        return $product;
    }
}
