<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Product;
use App\Services\ProductSaver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontApiTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $sku, array $data = [], array $related = []): Product
    {
        return app(ProductSaver::class)->save(null, $data + ['name' => "Product {$sku}", 'slug' => strtolower($sku), 'sku' => $sku, 'regular_price' => '10'], $related);
    }

    private function variant(string $sku, array $data = []): array
    {
        return $data + ['id' => null, 'variant_name' => $sku, 'sku' => $sku, 'attributes' => ['size' => $sku], 'regular_price' => null, 'sale_price' => null, 'status' => true];
    }

    /**
     * @return array<int, string>
     */
    private function skus(string $query = ''): array
    {
        return $this->getJson("/api/products?{$query}")->assertOk()->json('data.*.sku');
    }

    public function test_categories_come_with_their_subcategories_and_only_active_ones(): void
    {
        $racks = Category::create(['name' => 'RACKS', 'slug' => 'racks', 'image' => 'categories/r.jpg']);
        $sub = $racks->subcategories()->create(['name' => 'Rails', 'slug' => 'rails']);
        $racks->subcategories()->create(['name' => 'Off', 'slug' => 'off', 'status' => false]);
        Category::create(['name' => 'Hidden', 'slug' => 'hidden', 'status' => false]);
        Category::create(['name' => 'First', 'slug' => 'first', 'sort_order' => -1]);
        Category::create(['name' => 'Gone', 'slug' => 'gone'])->delete();
        $this->product('A', [], ['categories' => [$racks->id], 'subcategories' => [$sub->id]]);
        $this->product('B', ['published' => false], ['categories' => [$racks->id]]);

        $this->getJson('/api/categories')->assertOk()
            ->assertJsonPath('data.*.slug', ['first', 'racks'])
            ->assertJsonPath('data.1.products_count', 1)
            ->assertJsonPath('data.1.image', asset('storage/categories/r.jpg'))
            ->assertJsonPath('data.1.subcategories.*.slug', ['rails'])
            ->assertJsonPath('data.1.subcategories.0.products_count', 1);

        $this->getJson('/api/categories/racks')->assertOk()
            ->assertJsonPath('data.name', 'RACKS')
            ->assertJsonPath('data.products_count', 1)
            ->assertJsonPath('data.subcategories.*.slug', ['rails']);
        array_map(fn ($slug) => $this->getJson("/api/categories/{$slug}")->assertNotFound(), ['hidden', 'gone', 'nope']);
    }

    public function test_customers_never_see_hidden_products_or_the_cost_price(): void
    {
        $this->product('OK', ['cost_price' => '3.21']);
        $this->product('DRAFT', ['published' => false]);
        $this->product('OFF', ['status' => false]);
        $this->product('GONE')->delete();
        $this->product('HIDDEN', ['catalog_visibility' => 'hidden']);
        $this->product('CATALOG', ['catalog_visibility' => 'catalog']);
        $this->product('SEARCH', ['catalog_visibility' => 'search']);

        $this->assertSame(['CATALOG', 'OK'], $this->skus());
        $this->assertSame(['OK', 'SEARCH'], $this->skus('search=product'));

        array_map(fn ($slug) => $this->getJson("/api/products/{$slug}")->assertNotFound(), ['draft', 'off', 'gone', 'nope']);
        $this->getJson('/api/products/hidden')->assertOk();

        foreach (['/api/products', '/api/products/ok'] as $url) {
            $this->assertStringNotContainsString('cost', $this->getJson($url)->getContent());
            $this->assertStringNotContainsString('3.21', $this->getJson($url)->getContent());
        }
    }

    public function test_a_sale_price_counts_only_during_the_sale(): void
    {
        $this->product('NOW', ['sale_price' => '4.5', 'sale_price_starts_at' => now()->subDay(), 'sale_price_ends_at' => now()->addDay()]);
        $this->product('LATER', ['sale_price' => '3', 'sale_price_starts_at' => now()->addDay()]);
        $this->product('OVER', ['regular_price' => '20', 'sale_price' => '3', 'sale_price_ends_at' => now()->subDay()]);

        $this->assertSame(['NOW', 'LATER', 'OVER'], $this->skus('sort=price_asc'));
        $this->assertSame(['OVER', 'LATER', 'NOW'], $this->skus('sort=price_desc'));
        $this->assertSame(['NOW'], $this->skus('on_sale=1'));
        $this->assertSame(['LATER'], $this->skus('min_price=5&max_price=10'));

        $this->getJson('/api/products/now')->assertJsonPath('data.price', 4.5)->assertJsonPath('data.regular_price', 10)->assertJsonPath('data.on_sale', true);
        $this->getJson('/api/products/over')->assertJsonPath('data.price', 20)->assertJsonPath('data.sale_price', null);
        $this->getJson('/api/products/filters')->assertJsonPath('data.price', ['min' => 4.5, 'max' => 20]);
    }

    public function test_products_can_be_narrowed_down_and_paged(): void
    {
        $land = Category::create(['name' => 'LANDROVER', 'slug' => 'landrover']);
        $engine = $land->subcategories()->create(['name' => 'ENGINE', 'slug' => 'engine']);
        $camp = Category::create(['name' => 'CAMPING', 'slug' => 'camping']);
        $off = Category::create(['name' => 'OFF', 'slug' => 'off', 'status' => false]);

        $this->product('A', ['is_featured' => true], [
            'categories' => [$land->id, $off->id], 'subcategories' => [$engine->id], 'brands' => [['id' => null, 'name' => 'Nala']],
            'attributes' => ['rows' => [['id' => null, 'attribute_name' => 'MODEL', 'attribute_values' => ['DEFENDER', 'DISCOVERY'], 'is_visible' => true, 'is_global' => true]]],
        ]);
        $this->product('B', [], ['categories' => [$land->id], 'inventory' => ['manage_stock' => true, 'stock_quantity' => 0, 'backorders_allowed' => true]]);
        $this->product('C', [], ['categories' => [$camp->id], 'inventory' => ['manage_stock' => true, 'stock_quantity' => 0]]);
        $this->product('D', ['product_type' => 'variable'], ['variants' => ['rows' => [$this->variant('D-9')]]]);

        $this->assertSame(['A', 'B'], $this->skus('category=landrover'));
        $this->assertSame(['A', 'B', 'C'], $this->skus('category=landrover,camping'));
        $this->assertSame(['A'], $this->skus('category=landrover&subcategory=engine'));
        $this->assertSame([], $this->skus('category=camping&subcategory=engine'));
        $this->assertSame([], $this->skus('category=off'));
        $this->assertSame(['A'], $this->skus('featured=1'));
        $this->assertSame(['A'], $this->skus('brand=nala'));
        $this->assertSame(['A'], $this->skus('model=DISCOVERY'));
        $this->assertSame(['A', 'D'], $this->skus('availability=in_stock'));
        $this->assertSame(['B'], $this->skus('availability=on_backorder'));
        $this->assertSame(['B', 'C'], $this->skus('availability=on_backorder,out_of_stock'));
        $this->assertSame(['D'], $this->skus('search=d-9'));
        $this->assertSame(['D', 'C', 'B', 'A'], $this->skus('sort=latest'));

        $this->getJson('/api/products?per_page=3&page=2')->assertJsonPath('data.*.sku', ['D'])->assertJsonPath('meta.total', 4)->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/products/filters?category=landrover')
            ->assertJsonPath('data.brands', [['name' => 'Nala', 'slug' => 'nala', 'count' => 1]])
            ->assertJsonPath('data.models', ['DEFENDER', 'DISCOVERY'])
            ->assertJsonPath('data.availability.*.count', [1, 1, 0]);

        foreach (['per_page=500', 'sort=hack', 'availability=x', 'min_price=a', 'page=0', 'search[]=a'] as $bad) {
            $this->getJson("/api/products?{$bad}")->assertUnprocessable();
        }
    }

    public function test_the_product_page_has_everything(): void
    {
        $land = Category::create(['name' => 'LANDROVER', 'slug' => 'landrover']);
        $engine = $land->subcategories()->create(['name' => 'ENGINE', 'slug' => 'engine']);
        $links = ['categories' => [$land->id], 'subcategories' => [$engine->id]];
        $this->product('UP');
        $this->product('SAME', [], $links);

        $tee = $this->product('TEE', ['product_type' => 'variable', 'regular_price' => '30', 'upsells' => ['UP'], 'weight' => '1.5', 'short_description' => 'Short', 'description' => '<b>Long</b>'], $links + [
            'inventory' => ['manage_stock' => true, 'stock_quantity' => 5],
            'attributes' => ['rows' => [
                ['id' => null, 'attribute_name' => 'ENGINE', 'attribute_values' => ['Td5'], 'is_visible' => true, 'is_global' => true],
                ['id' => null, 'attribute_name' => 'Secret', 'attribute_values' => ['x'], 'is_visible' => false, 'is_global' => false],
            ]],
            'variants' => ['rows' => [$this->variant('S', ['regular_price' => '20', 'sale_price' => '15']), $this->variant('L'), $this->variant('OFF', ['regular_price' => '1', 'status' => false])]],
        ]);
        $tee->images()->createMany([
            ['image_path' => 'products/a.jpg', 'alt_text' => 'Back', 'sort_order' => 0],
            ['image_path' => 'products/b.jpg', 'sort_order' => 1, 'is_primary' => true],
        ]);

        $response = $this->getJson('/api/products/tee')->assertOk()
            ->assertJsonPath('data.price', 15)->assertJsonPath('data.on_sale', true)->assertJsonPath('data.price_varies', true)
            ->assertJsonPath('data.can_add_to_cart', false)
            ->assertJsonPath('data.image', asset('storage/products/b.jpg'))
            ->assertJsonPath('data.images.*.url', [asset('storage/products/b.jpg'), asset('storage/products/a.jpg')])
            ->assertJsonPath('data.subcategories.0.category.slug', 'landrover')
            ->assertJsonPath('data.attributes', [['name' => 'ENGINE', 'values' => ['Td5']]])
            ->assertJsonPath('data.weight_kg', 1.5)
            ->assertJsonPath('data.variants.*.sku', ['S', 'L'])
            ->assertJsonPath('data.variants.*.price', [15, 30])
            ->assertJsonPath('data.variants.0.options.size', 'S')
            ->assertJsonPath('data.variants.1.max_quantity', 5)
            ->assertJsonPath('related.*.sku', ['UP', 'SAME']);

        $this->assertSame($response->json(), $this->getJson("/api/products/{$tee->id}")->json());
        $this->assertSame(['TEE'], $this->skus('max_price=15&search=tee'));
    }

    public function test_only_the_storefront_may_read_the_api_from_a_browser(): void
    {
        config(['cors.allowed_origins' => ['http://localhost:3000', 'http://127.0.0.1:3000']]);

        $this->getJson('/api/categories', ['Origin' => 'http://localhost:3000'])->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
        $this->getJson('/api/categories', ['Origin' => 'http://evil.test'])->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->postJson('/api/products')->assertMethodNotAllowed();
    }
}
