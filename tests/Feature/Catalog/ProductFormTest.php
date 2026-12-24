<?php

namespace Tests\Feature\Catalog;

use App\Livewire\Admin\Products\ProductForm;
use App\Livewire\Admin\Products\ProductIndex;
use App\Models\Category;
use App\Models\CategorySubcategory;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ProductFormTest extends TestCase
{
    use RefreshDatabase;

    private Category $racks;

    private CategorySubcategory $roof;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(User::factory()->admin()->create());
        $this->racks = Category::create(['name' => 'Racks', 'slug' => 'racks']);
        $this->roof = $this->racks->subcategories()->create(['name' => 'Roof racks', 'slug' => 'roof-racks']);
    }

    private function filledForm(): Testable
    {
        return Livewire::test(ProductForm::class)
            ->set('name', 'Roof Rack Kit')
            ->set('sku', 'RRK')
            ->set('category_id', (string) $this->racks->id)
            ->set('regular_price', '500');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function fillVariant(Testable $form, int $index, array $values): Testable
    {
        $key = array_keys($form->get('variants'))[$index];

        foreach ($values as $field => $value) {
            $form->set("variants.{$key}.{$field}", $value);
        }

        return $form;
    }

    private function variableProduct(): Product
    {
        $product = Product::create(['name' => 'Rack', 'slug' => 'rack', 'sku' => 'RACK', 'regular_price' => 500, 'product_type' => 'variable', 'category_id' => $this->racks->id]);
        $product->variants()->create(['variant_name' => 'Small', 'sku' => 'A', 'attributes' => ['size' => 'Small', 'material' => 'Steel'], 'price' => 500]);
        $product->variants()->create(['variant_name' => 'Large', 'sku' => 'B', 'attributes' => ['size' => 'Large'], 'price' => 700]);

        foreach ([1, 2] as $n) {
            Storage::disk('public')->put("products/{$n}.jpg", 'x');
            $product->images()->create(['image' => "products/{$n}.jpg", 'sort_order' => $n, 'is_primary' => $n === 1]);
        }

        return $product;
    }

    public function test_pages_load(): void
    {
        $product = $this->variableProduct();

        $this->get('/admin/products')->assertOk()->assertSee('Rack')->assertSee('2 variants');
        $this->get('/admin/products/create')->assertOk()->assertSee('New product');
        $this->get("/admin/products/{$product->id}/edit")->assertOk()->assertSee('Edit product')->assertSee('products/1.jpg');
    }

    public function test_complete_variable_product_is_created(): void
    {
        $form = $this->filledForm()
            ->assertSet('slug', 'roof-rack-kit')
            ->set('subcategory_id', (string) $this->roof->id)
            ->set('sale_price', '450.50')
            ->set('weight', '12.5')
            ->set('is_featured', true)
            ->set('meta_title', 'Buy a rack')
            ->set('galleryUploads', [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.webp')])
            ->set('mainUpload', UploadedFile::fake()->image('main.png'))
            ->set('product_type', 'variable')
            ->call('addVariant')->call('addVariant');

        foreach ([['Small', '500'], ['Medium', '600'], ['Large', '700']] as $i => [$size, $price]) {
            $this->fillVariant($form, $i, ['variant_name' => "$size / Black", 'sku' => "RRK-$i", 'size' => $size, 'color' => 'Black', 'price' => $price]);
        }

        $form->call('save')->assertHasNoErrors()->assertRedirect('/admin/products');

        $product = Product::sole();
        $this->assertSame([$this->racks->id, $this->roof->id], [$product->category_id, $product->subcategory_id]);
        $this->assertSame(['500.00', '450.50', null, '12.500', null], [$product->regular_price, $product->sale_price, $product->cost_price, $product->weight, $product->length]);
        $this->assertTrue($product->is_featured);

        $this->assertSame(['500.00', '600.00', '700.00'], $product->variants()->orderBy('id')->pluck('price')->all());
        $this->assertSame(['size' => 'Medium', 'color' => 'Black'], $product->variants()->where('sku', 'RRK-1')->sole()->attributes);

        $this->assertCount(3, $product->images);
        $this->assertSame([false, false, true], $product->images->pluck('is_primary')->all());
        $product->images->each(fn ($image) => Storage::disk('public')->assertExists($image->image));
    }

    public function test_simple_product_with_a_category_only(): void
    {
        $this->filledForm()->call('save')->assertHasNoErrors();

        $this->assertNull(Product::sole()->subcategory_id);
        $this->assertSame(0, Product::sole()->variants()->count());
    }

    public function test_category_rules(): void
    {
        $camping = Category::create(['name' => 'Camping', 'slug' => 'camping']);
        $tents = $camping->subcategories()->create(['name' => 'Tents', 'slug' => 'tents']);

        $form = $this->filledForm()->assertSee('Roof racks')->assertDontSee('Tents');

        $form->set('subcategory_id', (string) $tents->id)->call('save')->assertHasErrors('subcategory_id');

        $form->set('category_id', (string) $camping->id)
            ->assertSet('subcategory_id', '')->assertSee('Tents')->assertDontSee('Roof racks');

        $form->set('category_id', '')->call('save')->assertHasErrors(['category_id' => 'required_without']);
        $form->set('category_id', '999')->call('save')->assertHasErrors(['category_id' => 'exists']);

        $this->assertSame(0, Product::count());

        // A subcategory alone is enough; its category is filled in.
        $form->set('category_id', '')->set('subcategory_id', (string) $tents->id)->call('save')->assertHasNoErrors();
        $this->assertSame($camping->id, Product::sole()->category_id);
    }

    public function test_price_and_type_rules(): void
    {
        $form = $this->filledForm()->set('sale_price', '500.01')
            ->call('save')->assertHasErrors(['sale_price' => 'lte'])
            ->set('sale_price', '500')->set('product_type', 'variable');

        $this->fillVariant($form, 0, ['variant_name' => 'S', 'sku' => 'S', 'sale_price' => '501']);
        $key = array_key_first($form->get('variants'));

        // No variant price: compared with the product price of 500.
        $form->call('save')->assertHasErrors("variants.{$key}.sale_price")
            ->set("variants.{$key}.price", '600')->call('save')->assertHasNoErrors();
    }

    public function test_variable_needs_variants_and_simple_refuses_them(): void
    {
        $form = $this->filledForm()->set('product_type', 'variable');
        $key = array_key_first($form->get('variants'));

        $form->call('removeVariant', $key)->call('save')->assertHasErrors('variants')
            ->call('addVariant');
        $this->fillVariant($form, 0, ['variant_name' => 'S', 'sku' => 'S']);
        $form->set('product_type', 'simple')->call('save')->assertHasErrors('variants');

        // An untouched row disappears when switching back to simple.
        $this->filledForm()->set('product_type', 'variable')->set('product_type', 'simple')
            ->assertSet('variants', [])->call('save')->assertHasNoErrors();
    }

    public function test_duplicate_skus_are_refused(): void
    {
        $this->variableProduct();
        Product::create(['name' => 'Old', 'slug' => 'old', 'sku' => 'OLD', 'regular_price' => 1, 'category_id' => $this->racks->id])->delete();

        $form = $this->filledForm();
        foreach (['RACK', 'OLD', 'A'] as $taken) {
            $form->set('sku', $taken)->call('save')->assertHasErrors('sku');
        }

        $form->set('sku', 'RRK')->set('product_type', 'variable')->call('addVariant');
        $keys = array_keys($form->get('variants'));
        $this->fillVariant($form, 0, ['variant_name' => 'X', 'sku' => 'X']);

        foreach (['A', 'RACK', 'OLD', 'rrk', 'x'] as $taken) {
            $this->fillVariant($form, 1, ['variant_name' => 'Y', 'sku' => $taken]);
            $form->call('save')->assertHasErrors("variants.{$keys[1]}.sku");
        }

        $this->assertSame(1, Product::count());
    }

    public function test_bad_images_are_refused_and_good_ones_kept(): void
    {
        $form = $this->filledForm()
            ->set('galleryUploads', [
                UploadedFile::fake()->image('ok.jpg'),
                UploadedFile::fake()->create('virus.svg', 5, 'image/svg+xml'),
                UploadedFile::fake()->image('huge.jpg')->size(5000),
            ])->assertHasErrors('galleryUploads');

        $this->assertCount(1, $form->get('newImages'));
    }

    public function test_primary_image_can_be_changed_and_images_removed_before_saving(): void
    {
        $form = $this->filledForm()
            ->set('mainUpload', UploadedFile::fake()->image('wrong.jpg'))
            ->set('mainUpload', UploadedFile::fake()->image('main.jpg'))
            ->set('galleryUploads', [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]);

        [$main, $a, $b] = array_keys($form->get('newImages'));

        $form->assertSet('primaryImage', $main)
            ->call('makePrimary', $b)->assertSet('primaryImage', $b)
            ->call('removeNewImage', $b)->assertSet('primaryImage', $main)
            ->call('makePrimary', $a)
            ->set("altTexts.{$a}", 'Side view')
            ->call('save')->assertHasNoErrors();

        $primary = Product::sole()->images()->where('is_primary', true)->sole();
        $this->assertSame('Side view', $primary->alt_text);
        $this->assertCount(2, Storage::disk('public')->files('products'));
    }

    public function test_editing_loads_everything_and_changes_only_what_was_edited(): void
    {
        $product = $this->variableProduct();
        [$small, $large] = $product->variants()->orderBy('id')->get()->all();
        [$first, $second] = $product->images->all();

        $form = Livewire::test(ProductForm::class, ['product' => $product])
            ->assertSet('category_id', (string) $this->racks->id)
            ->assertSet('primaryImage', (string) $first->id)
            ->assertSet("variants.saved{$small->id}.size", 'Small')
            ->set('name', 'Rack 2')->assertSet('slug', 'rack')
            ->set("variants.saved{$small->id}.price", '550')
            ->call('removeVariant', "saved{$large->id}")
            ->call('addVariant')
            ->call('removeSavedImage', $first->id)
            ->assertSet('primaryImage', (string) $second->id)
            ->set('galleryUploads', [UploadedFile::fake()->image('c.jpg')]);

        // The removed variant's SKU is free again for the new one.
        $this->fillVariant($form, 1, ['variant_name' => 'XL', 'sku' => 'B', 'size' => 'XL']);

        // Nothing is written before saving.
        $this->assertSame(2, $product->variants()->count());
        Storage::disk('public')->assertExists('products/1.jpg');

        $form->call('save')->assertHasNoErrors();

        $product = Product::sole();
        $this->assertSame('Rack 2', $product->name);
        $this->assertSame(['Small', 'XL'], $product->variants()->orderBy('id')->pluck('variant_name')->all());

        $small->refresh();
        $this->assertSame('550.00', $small->price);
        $this->assertEqualsCanonicalizing(['size' => 'Small', 'material' => 'Steel'], $small->attributes);

        $this->assertModelMissing($first);
        Storage::disk('public')->assertMissing('products/1.jpg');
        $this->assertSame([true, false], $product->images->pluck('is_primary')->all());
        $this->assertTrue($product->images->first()->is($second));
    }

    public function test_saving_without_changes_leaves_children_untouched(): void
    {
        $product = $this->variableProduct();
        $before = [$product->variants()->get()->toArray(), $product->images()->get()->toArray()];

        $this->travel(1)->hours();
        Livewire::test(ProductForm::class, ['product' => $product])->call('save')->assertHasNoErrors();

        $this->assertSame($before, [$product->variants()->get()->toArray(), $product->images()->get()->toArray()]);
    }

    public function test_two_variants_can_swap_skus(): void
    {
        $product = $this->variableProduct();
        [$small, $large] = $product->variants()->orderBy('id')->get()->all();

        Livewire::test(ProductForm::class, ['product' => $product])
            ->set("variants.saved{$small->id}.sku", 'B')
            ->set("variants.saved{$large->id}.sku", 'A')
            ->call('save')->assertHasNoErrors();

        $this->assertSame(['B', 'A'], [$small->refresh()->sku, $large->refresh()->sku]);
    }

    public function test_product_is_soft_deleted_and_status_toggled_from_the_list(): void
    {
        $product = $this->variableProduct();

        Livewire::test(ProductIndex::class)->call('toggleStatus', $product->id)->call('delete', $product->id);

        $this->assertSoftDeleted($product);
        $this->assertFalse(Product::withTrashed()->sole()->status);
        $this->assertSame(2, $product->variants()->count());
    }
}
