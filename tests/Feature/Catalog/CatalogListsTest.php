<?php

namespace Tests\Feature\Catalog;

use App\Livewire\Admin\AdminDashboard;
use App\Livewire\Admin\Inventory\InventoryIndex;
use App\Livewire\Admin\Products\ProductIndex;
use App\Livewire\Admin\Terms\BrandIndex;
use App\Livewire\Admin\Terms\TagIndex;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tag;
use App\Models\User;
use App\Services\ProductSaver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CatalogListsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $inventory
     */
    private function product(string $name, array $data = [], array $inventory = []): Product
    {
        return app(ProductSaver::class)->save(null, $data + [
            'name' => $name, 'slug' => str($name)->slug()->value(), 'sku' => 'SKU-'.$name, 'regular_price' => '10',
        ], ['inventory' => $inventory]);
    }

    /**
     * @return array<string, array{class-string, class-string}>
     */
    public static function terms(): array
    {
        return ['brands' => [BrandIndex::class, Brand::class], 'tags' => [TagIndex::class, Tag::class]];
    }

    #[DataProvider('terms')]
    public function test_brands_and_tags_can_be_added_edited_searched_and_deleted(string $page, string $model): void
    {
        $list = Livewire::test($page)
            ->call('save')->assertHasErrors(['name' => 'required'])
            ->set('name', 'Nala Gear')->assertSet('slug', 'nala-gear')
            ->call('save')->assertHasNoErrors()->assertSet('name', '')->assertSee('Nala Gear')
            ->set('name', 'Nala Gear')->call('save')->assertHasErrors(['name' => 'unique']);

        $term = $model::sole();
        $product = $this->product('Rack');
        $term->products()->attach($product);

        $list->call('edit', $term->id)->assertSet('slug', 'nala-gear')
            ->set('name', 'Nala')->call('save')->assertHasNoErrors()
            ->set('search', 'zzz')->assertDontSee('nala-gear')
            ->set('search', '')->assertSee('nala-gear');
        $this->assertSame(['Nala', 'nala-gear'], [$term->refresh()->name, $term->slug]);

        $list->call('delete', $term->id);
        $this->assertSame(0, $model::count());
        $this->assertNotSoftDeleted($product);
    }

    public function test_products_can_be_searched_and_filtered(): void
    {
        $category = Category::create(['name' => 'Racks', 'slug' => 'racks']);
        $brand = Brand::create(['name' => 'Nala', 'slug' => 'nala']);

        $alpha = $this->product('Alpha', ['gtin' => '999'], ['manage_stock' => true, 'stock_quantity' => 2, 'low_stock_threshold' => 3]);
        $alpha->categories()->attach($category);
        $beta = $this->product('Beta', ['published' => false, 'product_type' => 'variable'], ['stock_status' => 'out_of_stock']);
        $beta->variants()->create(['variant_name' => 'S', 'sku' => 'VAR-7']);
        $beta->brands()->attach($brand);

        $cases = [
            ['search', 'alp', 'Alpha'], ['search', 'SKU-Beta', 'Beta'], ['search', '999', 'Alpha'], ['search', 'VAR-7', 'Beta'],
            ['category', (string) $category->id, 'Alpha'], ['category', 'none', 'Beta'], ['brand', (string) $brand->id, 'Beta'],
            ['type', 'variable', 'Beta'], ['stock', 'low', 'Alpha'], ['stock', 'in_stock', 'Alpha'], ['stock', 'out_of_stock', 'Beta'],
            ['status', 'draft', 'Beta'], ['status', 'published', 'Alpha'],
        ];

        foreach ($cases as [$filter, $value, $expected]) {
            $names = Livewire::test(ProductIndex::class)->set($filter, $value)->viewData('products')->pluck('name')->all();
            $this->assertSame([$expected], $names, "$filter = $value");
        }

        Livewire::test(ProductIndex::class)->set('stock', 'low')->call('clearFilters')->assertSee('Alpha')->assertSee('Beta');
    }

    public function test_bulk_actions_change_only_ticked_products(): void
    {
        [$a, $b, $c] = [$this->product('A'), $this->product('B'), $this->product('C')];
        $ids = [(string) $a->id, (string) $b->id];

        $page = Livewire::test(ProductIndex::class)
            ->set('bulkAction', 'delete')->call('applyBulkAction')->assertSee('Tick at least one product')
            ->set('selected', $ids)->set('bulkAction', 'unpublish')->call('applyBulkAction')->assertSee('2 products updated')
            ->set('selected', $ids)->set('bulkAction', 'deactivate')->call('applyBulkAction');
        $this->assertSame([false, false, true], Product::orderBy('id')->pluck('published')->all());
        $this->assertSame([false, false, true], Product::orderBy('id')->pluck('status')->all());

        $page->set('selected', $ids)->set('bulkAction', 'delete')->call('applyBulkAction')->assertSet('selected', []);
        $this->assertSame([$c->id], Product::pluck('id')->all());
    }

    public function test_changing_page_or_filter_unticks_products(): void
    {
        $product = $this->product('A');
        for ($i = 0; $i < 20; $i++) {
            $this->product("P{$i}");
        }

        Livewire::test(ProductIndex::class)
            ->set('selected', [(string) $product->id])->call('nextPage')->assertSet('selected', [])
            ->set('selected', [(string) $product->id])->set('search', 'P1')->assertSet('selected', []);
    }

    public function test_stock_is_edited_from_the_inventory_page(): void
    {
        $product = $this->product('Rack');
        $id = $product->inventory->id;

        $page = Livewire::test(InventoryIndex::class)->assertSee('Rack')
            ->call('edit', $id)->set('manage_stock', true)
            ->call('save')->assertHasErrors(['stock_quantity' => 'required'])
            ->set('stock_quantity', '-1')->call('save')->assertHasErrors('stock_quantity')
            ->set('stock_quantity', '2')->set('low_stock_threshold', '5')
            ->call('save')->assertHasNoErrors()->assertSee('Low stock');
        $this->assertSame([2, 5], [$product->inventory()->sole()->stock_quantity, $product->inventory()->sole()->low_stock_threshold]);

        $page->set('stock', 'out_of_stock')->assertDontSee('SKU-Rack')->set('stock', 'low')->assertSee('SKU-Rack')->set('stock', '');

        $page->call('edit', $id)->set('stock_quantity', '0')->call('save')->assertHasNoErrors();
        $this->assertSame('out_of_stock', $product->inventory()->sole()->stock_status->value);

        // Backorders keep a product buyable at zero.
        $page->call('edit', $id)->set('backorders_allowed', true)->call('save');
        $this->assertSame('in_stock', $product->inventory()->sole()->stock_status->value);

        $product->delete();
        $page->call('$refresh')->assertDontSee('SKU-Rack');
    }

    public function test_dashboard_counts_real_products(): void
    {
        $this->product('Rack', [], ['stock_status' => 'out_of_stock']);
        $this->product('Winch', ['published' => false]);

        $this->get('/admin/dashboard')->assertOk()->assertSee('Winch')
            ->assertSeeInOrder(['Category Management', 'Subcategory Management', 'Product Management', 'Brand Management', 'Tag Management', 'Inventory Management'])
            ->assertDontSee('Sample sales data');

        $attention = Livewire::test(AdminDashboard::class)->instance()->attention;
        $this->assertSame([1, 0, 1, 2], array_column($attention, 'count'));
    }
}
