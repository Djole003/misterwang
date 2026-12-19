<?php

namespace Tests\Feature;

use App\Models\AddOn;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminCategoryTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->editor = $this->createUser('editor');
    }

    public function test_editor_sees_categories_with_product_counts(): void
    {
        $category = Category::create(['name' => 'Supe', 'slug' => 'supe']);
        $this->createProduct($category);

        $this->actingAs($this->editor)
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Supe')
            ->assertSee('supe');

        $this->actingAs($this->editor)->get(route('admin.categories.create'))->assertOk();
        $this->actingAs($this->editor)->get(route('admin.categories.edit', $category))->assertOk();
    }

    public function test_editor_can_create_category_with_generated_slug(): void
    {
        $this->actingAs($this->editor)
            ->post(route('admin.categories.store'), ['name' => 'Jela sa mesom', 'slug' => ''])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('categories', ['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
    }

    public function test_slug_must_be_unique(): void
    {
        Category::create(['name' => 'Supe', 'slug' => 'supe']);

        $this->actingAs($this->editor)
            ->post(route('admin.categories.store'), ['name' => 'Supe 2', 'slug' => 'supe'])
            ->assertSessionHasErrors('slug');

        $this->assertSame(1, Category::count());
    }

    public function test_editor_can_update_category(): void
    {
        $category = Category::create(['name' => 'Supe', 'slug' => 'supe']);

        $this->actingAs($this->editor)
            ->put(route('admin.categories.update', $category), ['name' => 'Čorbe i supe', 'slug' => 'corbe-i-supe'])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Čorbe i supe', 'slug' => 'corbe-i-supe']);
    }

    public function test_slug_used_in_price_rules_cannot_change(): void
    {
        $drinks = Category::create(['name' => 'Piće', 'slug' => 'pice']);

        $this->actingAs($this->editor)
            ->put(route('admin.categories.update', $drinks), ['name' => 'Pića', 'slug' => 'pica'])
            ->assertSessionHasErrors('slug');

        $this->assertSame('pice', $drinks->fresh()->slug);

        // Naziv može da se promeni ako slug ostaje isti
        $this->actingAs($this->editor)
            ->put(route('admin.categories.update', $drinks), ['name' => 'Pića', 'slug' => 'pice'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Pića', $drinks->fresh()->name);
    }

    public function test_category_with_products_cannot_be_deleted(): void
    {
        $category = Category::create(['name' => 'Supe', 'slug' => 'supe']);
        $product = $this->createProduct($category);

        $this->actingAs($this->editor)
            ->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('error');

        $this->assertModelExists($category);
        $this->assertModelExists($product);
    }

    public function test_empty_category_is_deleted_and_addon_links_removed(): void
    {
        $category = Category::create(['name' => 'Akcije', 'slug' => 'akcije']);
        $addOn = AddOn::create(['name' => 'Pirinač', 'price' => 150]);
        $category->addOns()->attach($addOn);

        $this->actingAs($this->editor)
            ->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('success');

        $this->assertModelMissing($category);
        $this->assertModelExists($addOn);
        $this->assertDatabaseMissing('category_add_on', ['category_id' => $category->id]);
    }

    public function test_restaurant_admin_cannot_manage_categories(): void
    {
        $admin = $this->createUser('admin');

        $this->actingAs($admin)->get(route('admin.categories.index'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.categories.store'), ['name' => 'X'])->assertForbidden();
    }

    private function createUser(string $role): User
    {
        return User::forceCreate([
            'name' => ucfirst($role),
            'email' => $role.'@example.test',
            'password' => Hash::make('password'),
            'role' => $role,
        ]);
    }

    private function createProduct(Category $category): Product
    {
        return Product::create([
            'name' => 'Proizvod',
            'price_delivery' => 500,
            'price_takeaway' => 450,
            'category_id' => $category->id,
        ]);
    }
}
