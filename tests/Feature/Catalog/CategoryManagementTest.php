<?php

namespace Tests\Feature\Catalog;

use App\Livewire\Admin\Categories\CategoryForm;
use App\Livewire\Admin\Categories\CategoryIndex;
use App\Livewire\Admin\Subcategories\SubcategoryForm;
use App\Livewire\Admin\Subcategories\SubcategoryIndex;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(User::factory()->admin()->create());
    }

    private function category(string $name = 'Racks'): Category
    {
        return Category::create(['name' => $name, 'slug' => str($name)->slug()]);
    }

    public function test_pages_load_for_admins(): void
    {
        $category = $this->category();
        $sub = $category->subcategories()->create(['name' => 'Roof racks', 'slug' => 'roof-racks']);

        $this->get('/admin/categories')->assertOk()->assertSee('Racks');
        $this->get('/admin/categories/create')->assertOk()->assertSee('New category');
        $this->get("/admin/categories/{$category->id}/edit")->assertOk()->assertSee('Edit category');
        $this->get('/admin/subcategories')->assertOk()->assertSee('Roof racks');
        $this->get("/admin/subcategories/create?category={$category->id}")->assertOk()->assertSee('New subcategory');
        $this->get("/admin/subcategories/{$sub->id}/edit")->assertOk()->assertSee('Edit subcategory');
    }

    public function test_customers_and_guests_are_kept_out(): void
    {
        $category = $this->category();
        $customer = User::factory()->customer()->create();
        $urls = [
            '/admin/categories', '/admin/categories/create', "/admin/categories/{$category->id}/edit",
            '/admin/subcategories', '/admin/products', '/admin/products/create',
            '/admin/brands', '/admin/tags', '/admin/inventory',
        ];

        foreach ($urls as $url) {
            $this->actingAs($customer)->get($url)->assertForbidden();
        }

        auth()->logout();

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_livewire_actions_are_refused_after_losing_the_admin_role(): void
    {
        $category = $this->category();
        $page = Livewire::test(CategoryIndex::class);

        $this->actingAs(User::factory()->customer()->create());

        $page->call('delete', $category->id)->assertForbidden();
        $this->assertNotSoftDeleted($category);
    }

    public function test_category_can_be_created_with_an_image_and_automatic_slug(): void
    {
        $this->category('Racks');

        Livewire::test(CategoryForm::class)
            ->set('name', 'Racks')
            ->assertSet('slug', 'racks-2')
            ->set('slug', 'My Racks')
            ->assertSet('slug', 'my-racks')
            ->set('name', 'Racks and more')
            ->assertSet('slug', 'my-racks')
            ->set('image', UploadedFile::fake()->image('racks.jpg'))
            ->set('sort_order', '3')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect('/admin/categories');

        $category = Category::where('slug', 'my-racks')->sole();
        $this->assertSame(3, $category->sort_order);
        $this->assertTrue($category->status);
        $this->assertNull($category->description);
        Storage::disk('public')->assertExists($category->image);
    }

    public function test_category_edit_replaces_and_removes_the_image(): void
    {
        Storage::disk('public')->put('categories/old.jpg', 'x');
        $category = $this->category();
        $category->update(['image' => 'categories/old.jpg']);

        Livewire::test(CategoryForm::class, ['category' => $category])
            ->assertSet('name', 'Racks')
            ->set('name', 'Renamed')
            ->assertSet('slug', 'racks')
            ->set('image', UploadedFile::fake()->image('new.png'))
            ->call('save')->assertHasNoErrors();

        $new = $category->refresh()->image;
        $this->assertSame('Renamed', $category->name);
        Storage::disk('public')->assertMissing('categories/old.jpg');
        Storage::disk('public')->assertExists($new);

        Livewire::test(CategoryForm::class, ['category' => $category])
            ->call('removeImage')->call('save')->assertHasNoErrors();

        $this->assertNull($category->refresh()->image);
        Storage::disk('public')->assertMissing($new);
    }

    public function test_category_validation(): void
    {
        $this->category()->delete();

        Livewire::test(CategoryForm::class)
            ->call('save')->assertHasErrors(['name' => 'required'])
            ->set('name', 'X')->set('slug', 'racks')
            ->call('save')->assertHasErrors(['slug' => 'unique'])
            ->set('image', UploadedFile::fake()->create('file.pdf', 10, 'application/pdf'))
            ->assertHasErrors('image')->assertSet('image', null)
            ->set('image', UploadedFile::fake()->image('big.jpg')->size(5000))
            ->assertHasErrors('image');
    }

    public function test_status_can_be_toggled(): void
    {
        $category = $this->category();

        Livewire::test(CategoryIndex::class)->call('toggleStatus', $category->id);

        $this->assertFalse($category->refresh()->status);
    }

    public function test_deleting_a_category_soft_deletes_it_with_its_subcategories(): void
    {
        $category = $this->category();
        $sub = $category->subcategories()->create(['name' => 'Roof', 'slug' => 'roof']);

        Livewire::test(CategoryIndex::class)->call('delete', $category->id)->assertSee('deleted');

        $this->assertSoftDeleted($category);
        $this->assertSoftDeleted($sub);
    }

    public function test_categories_and_subcategories_with_products_cannot_be_deleted(): void
    {
        $category = $this->category();
        $sub = $category->subcategories()->create(['name' => 'Roof', 'slug' => 'roof']);
        $product = Product::create(['name' => 'P', 'slug' => 'p']);
        $product->categories()->attach($category);
        $product->subcategories()->attach($sub);

        Livewire::test(CategoryIndex::class)->call('delete', $category->id)->assertSee('still has 1 product');
        Livewire::test(SubcategoryIndex::class)->call('delete', $sub->id)->assertSee('still has 1 product');

        $this->assertNotSoftDeleted($category);
        $this->assertNotSoftDeleted($sub);
    }

    public function test_subcategories_are_created_edited_and_deleted_with_a_parent_category(): void
    {
        $racks = $this->category('Racks');
        $camping = $this->category('Camping');

        Livewire::test(SubcategoryForm::class)
            ->set('name', 'Accessories')->call('save')->assertHasErrors(['category_id' => 'required'])
            ->set('category_id', '999')->call('save')->assertHasErrors(['category_id' => 'exists']);

        // The same name is fine under two different parents.
        foreach ([$racks, $camping] as $category) {
            Livewire::test(SubcategoryForm::class)
                ->set('category_id', (string) $category->id)
                ->set('name', 'Accessories')
                ->assertSet('slug', 'accessories')
                ->call('save')->assertHasNoErrors()
                ->assertRedirect("/admin/subcategories?category={$category->id}");
        }

        $sub = $racks->subcategories()->sole();

        Livewire::test(SubcategoryForm::class)
            ->set('category_id', (string) $racks->id)
            ->set('name', 'Other')->set('slug', 'accessories')
            ->call('save')->assertHasErrors(['slug' => 'unique']);

        Livewire::test(SubcategoryForm::class, ['subcategory' => $sub])
            ->assertSet('category_id', (string) $racks->id)
            ->set('name', 'Rack parts')->call('save')->assertHasNoErrors();
        $this->assertSame('Rack parts', $sub->refresh()->name);

        Livewire::test(SubcategoryIndex::class)
            ->assertSee('Rack parts')->assertSee('Accessories')
            ->set('category', (string) $racks->id)->assertSee('Rack parts')->assertDontSee('Accessories')
            ->call('delete', $sub->id);
        $this->assertSoftDeleted($sub);
        $this->assertSame(1, $camping->subcategories()->count());
    }

    public function test_moving_a_subcategory_puts_its_products_in_the_new_parent(): void
    {
        [$racks, $camping] = [$this->category('Racks'), $this->category('Camping')];
        $sub = $racks->subcategories()->create(['name' => 'Tents', 'slug' => 'tents']);
        $product = Product::create(['name' => 'P', 'slug' => 'p']);
        $product->categories()->attach($racks);
        $product->subcategories()->attach($sub);

        Livewire::test(SubcategoryForm::class, ['subcategory' => $sub])
            ->set('category_id', (string) $camping->id)->call('save')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing([$racks->id, $camping->id], $product->categories()->pluck('category.id')->all());
    }
}
