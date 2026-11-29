<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminProductTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->editor = User::forceCreate([
            'name' => 'Editor',
            'email' => 'editor@example.test',
            'password' => Hash::make('password'),
            'role' => 'editor',
        ]);

        $this->category = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
    }

    public function test_index_create_and_edit_pages_render(): void
    {
        $product = $this->createProduct();

        $this->actingAs($this->editor)->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Dostava: 1.000 RSD')          // novi format cene u listi (Faza 3)
            ->assertSee('Preuzimanje: 900 RSD');

        $this->actingAs($this->editor)->get(route('admin.products.create'))
            ->assertOk()
            ->assertSee('name="category_id"', false);

        $this->actingAs($this->editor)->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('name="price_delivery"', false)
            ->assertSee('name="price_takeaway"', false);
    }

    public function test_editor_can_create_product_with_delivery_and_takeaway_prices(): void
    {
        Storage::fake('public');

        $this->actingAs($this->editor)
            ->post(route('admin.products.store'), [
                'name' => 'Kung pao piletina',
                'description' => 'Ljuto',
                'price_delivery' => 990,
                'price_takeaway' => 890,
                'category_id' => $this->category->id,
                'has_size' => '1',
                'has_sos' => '0',
                'has_meat' => '1',
                'has_rice_option' => '0',
                'image' => UploadedFile::fake()->image('jelo.jpg'),
            ])
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHasNoErrors();

        $product = Product::sole();

        $this->assertSame('Kung pao piletina', $product->name);
        $this->assertEquals(990, $product->price_delivery);
        $this->assertEquals(890, $product->price_takeaway);
        $this->assertSame($this->category->id, (int) $product->category_id);
        $this->assertTrue((bool) $product->has_size);
        $this->assertFalse((bool) $product->has_sos);
        $this->assertTrue((bool) $product->has_meat);
        $this->assertStringStartsWith('storage/products/', $product->image_path);
        Storage::disk('public')->assertExists(substr($product->image_path, strlen('storage/')));
    }

    public function test_store_validates_prices_and_category(): void
    {
        $this->actingAs($this->editor)
            ->post(route('admin.products.store'), ['name' => 'Bez cene', 'category_id' => 999])
            ->assertSessionHasErrors(['price_delivery', 'price_takeaway', 'category_id']);

        $this->assertSame(0, Product::count());
    }

    public function test_editor_can_update_product_without_deleting_asset_image(): void
    {
        Storage::fake('public');
        $product = $this->createProduct();
        $otherCategory = Category::create(['name' => 'Piće', 'slug' => 'pice']);

        $this->actingAs($this->editor)
            ->put(route('admin.products.update', $product), [
                'name' => 'Novo ime',
                'description' => null,
                'price_delivery' => 1200,
                'price_takeaway' => 1100,
                'category_id' => $otherCategory->id,
                'has_size' => '0',
            ])
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHasNoErrors();

        $product->refresh();

        $this->assertSame('Novo ime', $product->name);
        $this->assertEquals(1200, $product->price_delivery);
        $this->assertEquals(1100, $product->price_takeaway);
        $this->assertSame($otherCategory->id, (int) $product->category_id);
        $this->assertFalse((bool) $product->has_size);
        $this->assertSame('assets/jelo.jpg', $product->image_path);
    }

    public function test_editor_can_delete_product(): void
    {
        $product = $this->createProduct();

        $this->actingAs($this->editor)
            ->delete(route('admin.products.destroy', $product))
            ->assertRedirect(route('admin.products.index'));

        $this->assertModelMissing($product);
    }

    public function test_toggle_availability_still_works(): void
    {
        $product = $this->createProduct();
        $restaurant = Restaurant::create(['name' => 'Lokal 1', 'slug' => 'lokal-1']);

        // Proizvod koji još nije u ponudi lokala se prvim klikom dodaje kao dostupan ("Dodaj u ponudu")
        $this->actingAs($this->editor)
            ->withSession(['restaurant_id' => $restaurant->id])
            ->postJson(route('admin.products.toggleAvailability', $product))
            ->assertOk()
            ->assertJson(['is_available' => true]);

        // Sledeći klik obrće dostupnost
        $this->actingAs($this->editor)
            ->withSession(['restaurant_id' => $restaurant->id])
            ->postJson(route('admin.products.toggleAvailability', $product))
            ->assertOk()
            ->assertJson(['is_available' => false]);

        $this->assertFalse((bool) RestaurantProductStatus::where('product_id', $product->id)->value('is_available'));
    }

    private function createProduct(): Product
    {
        return Product::create([
            'name' => 'Piletina',
            'description' => 'Opis',
            'price_delivery' => 1000,
            'price_takeaway' => 900,
            'category_id' => $this->category->id,
            'image_path' => 'assets/jelo.jpg',
            'has_size' => true,
        ]);
    }
}
