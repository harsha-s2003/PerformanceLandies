<?php

namespace Tests\Feature\Catalog;

use App\Enums\StockStatus;
use App\Livewire\Admin\Products\ProductForm;
use App\Livewire\Admin\Products\ProductIndex;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CategorySubcategory;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Tag;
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
            ->set('categoryIds', [(string) $this->racks->id])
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
        $product = Product::create(['name' => 'Rack', 'slug' => 'rack', 'sku' => 'RACK', 'regular_price' => 500, 'product_type' => 'variable']);
        $product->categories()->attach($this->racks);
        $product->variants()->create(['variant_name' => 'Small', 'sku' => 'A', 'attributes' => ['size' => 'Small', 'material' => 'Steel'], 'regular_price' => 500]);
        $product->variants()->create(['variant_name' => 'Large', 'sku' => 'B', 'attributes' => ['size' => 'Large'], 'regular_price' => 700]);

        foreach ([1, 2] as $n) {
            Storage::disk('public')->put("products/{$n}.jpg", 'x');
            $product->images()->create(['image_path' => "products/{$n}.jpg", 'sort_order' => $n - 1, 'is_primary' => $n === 1]);
        }

        return $product;
    }

    public function test_pages_load(): void
    {
        $product = $this->variableProduct();

        $this->get('/admin/products')->assertOk()->assertSee('Rack')->assertSee('2 variants');
        $this->get('/admin/products/create')->assertOk()->assertSee('New product');
        $this->get("/admin/products/{$product->id}/edit")->assertOk()->assertSee('Edit product')->assertSee('products/1.jpg');
        $this->get("/admin/products/{$product->id}")->assertOk()->assertSee('material: Steel')->assertSee('products/2.jpg');
    }

    public function test_complete_variable_product_is_created(): void
    {
        $form = $this->filledForm()
            ->assertSet('slug', 'roof-rack-kit')
            ->set('subcategoryIds', [(string) $this->roof->id])
            ->set('sale_price', '450.50')
            ->set('weight', '12.5')
            ->set('is_featured', true)
            ->set('meta_title', 'Buy a rack')
            ->set('galleryUploads', [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.webp')])
            ->set('mainUpload', UploadedFile::fake()->image('main.png'))
            ->set('product_type', 'variable')
            ->call('addVariant')->call('addVariant');

        foreach ([['Small', '500'], ['Medium', '600'], ['Large', '700']] as $i => [$size, $price]) {
            $this->fillVariant($form, $i, ['variant_name' => "$size / Black", 'sku' => "RRK-$i", 'size' => $size, 'color' => 'Black', 'regular_price' => $price]);
        }

        $form->call('save')->assertHasNoErrors()->assertRedirect('/admin/products');

        $product = Product::sole();
        $this->assertSame([$this->racks->id, $this->roof->id], [$product->categories()->sole()->id, $product->subcategories()->sole()->id]);
        $this->assertSame(['500.00000', '450.50000', null, '12.5000', null], [$product->regular_price, $product->sale_price, $product->cost_price, $product->weight, $product->length]);
        $this->assertTrue($product->is_featured);

        $this->assertSame(['500.00000', '600.00000', '700.00000'], $product->variants()->orderBy('id')->pluck('regular_price')->all());
        $this->assertSame(['size' => 'Medium', 'color' => 'Black'], $product->variants()->where('sku', 'RRK-1')->sole()->attributes);

        $this->assertCount(3, $product->images);
        $this->assertSame([true, false, false], $product->images->pluck('is_primary')->all());
        $product->images->each(fn ($image) => Storage::disk('public')->assertExists($image->image_path));
    }

    public function test_simple_product_with_a_category_only(): void
    {
        $this->filledForm()->call('save')->assertHasNoErrors();

        $this->assertSame(0, Product::sole()->subcategories()->count());
        $this->assertSame(0, Product::sole()->variants()->count());
    }

    public function test_category_rules(): void
    {
        $camping = Category::create(['name' => 'Camping', 'slug' => 'camping']);
        $tents = $camping->subcategories()->create(['name' => 'Tents', 'slug' => 'tents']);

        $form = $this->filledForm()->assertSee('Roof racks')->assertDontSee('Tents');
        $form->set('subcategoryIds', [(string) $tents->id])->call('save')->assertHasErrors('subcategoryIds.0');
        $form->set('categoryIds', ['999'])->call('save')->assertHasErrors('categoryIds.0');
        $this->assertSame(0, Product::count());

        // Several categories, each with a subcategory.
        $form->set('categoryIds', [(string) $this->racks->id, (string) $camping->id])
            ->assertSee('Tents')->assertSee('Roof racks')
            ->set('subcategoryIds', [(string) $this->roof->id, (string) $tents->id])
            ->call('save')->assertHasNoErrors();

        $product = Product::sole();
        $this->assertSame([2, 2], [$product->categories()->count(), $product->subcategories()->count()]);

        // Unticking a category drops its subcategories; no category at all is allowed.
        $form = Livewire::test(ProductForm::class, ['product' => $product])
            ->set('categoryIds', [(string) $camping->id])->assertSet('subcategoryIds', [(string) $tents->id])
            ->call('save')->assertHasNoErrors();
        $this->assertSame([$tents->id], $product->subcategories()->pluck('category_subcategory.id')->all());

        $form->set('categoryIds', [])->call('save')->assertHasNoErrors();
        $this->assertSame([0, 0], [$product->categories()->count(), $product->subcategories()->count()]);
    }

    public function test_price_and_type_rules(): void
    {
        $form = $this->filledForm()->set('sale_price', '500.01')
            ->call('save')->assertHasErrors('sale_price')
            ->set('sale_price', '500')->set('product_type', 'variable');

        $this->fillVariant($form, 0, ['variant_name' => 'S', 'sku' => 'S', 'sale_price' => '501']);
        $key = array_key_first($form->get('variants'));

        // No variant price: compared with the product price of 500.
        $form->call('save')->assertHasErrors("variants.{$key}.sale_price")
            ->set("variants.{$key}.regular_price", '600')->call('save')->assertHasNoErrors();
    }

    public function test_variable_needs_variants_and_simple_refuses_them(): void
    {
        $form = $this->filledForm()->set('product_type', 'variable');
        $key = array_key_first($form->get('variants'));

        $form->call('removeVariant', $key)->call('save')->assertHasErrors('variants')
            ->call('addVariant');
        $this->fillVariant($form, 0, ['variant_name' => 'S', 'sku' => 'S']);
        $form->set('product_type', 'simple')->call('save')->assertHasNoErrors();
        $this->assertSame(0, Product::sole()->variants()->count());

        // Saved variants are never dropped just by changing the type.
        Product::sole()->forceDelete();
        $product = $this->variableProduct();
        Livewire::test(ProductForm::class, ['product' => $product])
            ->set('product_type', 'simple')->call('save')->assertHasErrors('product_type');
        $this->assertSame(2, $product->variants()->count());
    }

    public function test_duplicate_skus_are_refused(): void
    {
        $this->variableProduct();
        Product::create(['name' => 'Old', 'slug' => 'old', 'sku' => 'OLD', 'regular_price' => 1])->delete();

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
            ->call('removeImage', $b)->assertSet('primaryImage', $main)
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
            ->assertSet('categoryIds', [(string) $this->racks->id])
            ->assertSet('regular_price', '500.00')
            ->assertSet('primaryImage', (string) $first->id)
            ->assertSet("variants.saved{$small->id}.size", 'Small')
            ->set('name', 'Rack 2')->assertSet('slug', 'rack')
            ->set("variants.saved{$small->id}.regular_price", '550')
            ->call('removeVariant', "saved{$large->id}")
            ->call('addVariant')
            ->call('removeImage', (string) $first->id)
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
        $this->assertSame('550.00000', $small->regular_price);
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

    public function test_every_section_is_saved_and_loaded_again(): void
    {
        $brand = Brand::create(['name' => 'NALA GEAR', 'slug' => 'nala-gear']);
        $tag = Tag::create(['name' => 'Defender', 'slug' => 'defender']);

        $form = $this->filledForm()
            ->set(['gtin' => '0123456789012', 'mpn' => 'MPN-1', 'published' => false, 'regular_price' => '1105.2273',
                'sale_price' => '900', 'sale_price_starts_at' => '2027-01-01T09:00', 'sale_price_ends_at' => '2027-01-31T18:30',
                'tax_status' => 'none', 'tax_class' => 'gst', 'shipping_class' => 'bulky', 'country_of_origin' => 'Australia',
                'manage_stock' => true, 'stock_quantity' => '4', 'low_stock_threshold' => '5', 'sold_individually' => true])
            ->call('selectTerm', 'brand', $brand->id)
            ->set('tagSearch', 'Defender')->call('addTerm', 'tag')
            ->set('tagSearch', 'New tag')->call('addTerm', 'tag')
            ->set('tagSearch', 'new TAG')->call('addTerm', 'tag')
            ->call('addSpec');

        $this->assertSame(1, Tag::count(), 'A new tag is only created on save.');
        $this->assertSame(['PL-CATEGORY', 'ENGINE', 'MODEL', 'PL-YEAR', ''], array_column($form->get('specs'), 'name'));
        [, $engine, $model, , $custom] = array_keys($form->get('specs'));

        $form->set("specs.{$engine}.values", ['300Tdi', 'Td5'])
            ->set("specs.{$model}.values", ['Defender 110'])->set("specs.{$model}.visible", false)
            ->set("specs.{$custom}.name", 'Material')
            ->call('save')->assertHasErrors("specs.{$custom}.name")
            ->set("specs.{$custom}.values", ['Steel'])
            ->call('moveSpec', $custom, -1)
            ->call('save')->assertHasNoErrors();

        $product = Product::sole();
        $this->assertSame(['0123456789012', 'MPN-1', false, '1105.22730', 'none', 'gst', 'bulky', 'Australia'], [
            $product->gtin, $product->mpn, $product->published, $product->regular_price, $product->tax_status, $product->tax_class, $product->shipping_class, $product->country_of_origin,
        ]);
        $this->assertSame('2027-01-31 18:30', $product->sale_price_ends_at->format('Y-m-d H:i'));
        $this->assertSame(['NALA GEAR'], $product->brands->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['Defender', 'New tag'], $product->tags->pluck('name')->all());
        $this->assertSame(['ENGINE', 'MODEL', 'Material'], $product->productAttributes->pluck('attribute_name')->all());
        $this->assertSame(['300Tdi', 'Td5'], $product->productAttributes[0]->attribute_values);
        $this->assertFalse($product->productAttributes[1]->is_visible);
        $this->assertSame([4, StockStatus::InStock, true], [$product->inventory->stock_quantity, $product->inventory->stock_status, $product->inventory->isLow()]);

        // Saving again, changing three things, must not create duplicates.
        $form = Livewire::test(ProductForm::class, ['product' => $product])
            ->assertSet('regular_price', '1105.2273')->assertSet('sale_price_starts_at', '2027-01-01T09:00')->assertSet('stock_quantity', '4')
            ->call('removeTerm', 'tag', 0)
            ->call('removeSpec', 'saved'.$product->productAttributes[1]->id)
            ->set('stock_quantity', '0')
            ->call('save')->assertHasNoErrors();

        $product = Product::sole();
        $this->assertSame([1, 2, 2, 1], [Inventory::count(), Tag::count(), $product->productAttributes->count(), $product->tags->count()]);
        $this->assertSame(StockStatus::OutOfStock, $product->inventory->stock_status);
        $this->assertSame('1105.22730', $product->regular_price);
        $this->get("/admin/products/{$product->id}")->assertOk()->assertSee('300Tdi')->assertSee('NALA GEAR');
    }

    public function test_field_rules_for_price_dates_stock_and_optional_sku(): void
    {
        $this->filledForm()->set('regular_price', '')
            ->call('save')->assertHasErrors(['regular_price' => 'required'])
            ->set('regular_price', '10')
            ->set('sale_price_starts_at', '2027-02-01T00:00')->set('sale_price_ends_at', '2027-01-01T00:00')
            ->set('manage_stock', true)
            ->call('save')->assertHasErrors(['sale_price_ends_at' => 'after', 'stock_quantity' => 'required'])
            ->set('sale_price_ends_at', '')->set('manage_stock', false)->set('sku', '')
            ->call('save')->assertHasNoErrors();

        $this->filledForm()->set('sku', '')->call('save')->assertHasNoErrors();
        $this->assertSame([null, null], Product::pluck('sku')->all());
    }

    public function test_images_are_saved_in_the_chosen_order(): void
    {
        $form = $this->filledForm()->set('galleryUploads', [
            UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg'), UploadedFile::fake()->image('c.jpg'),
        ]);
        [$a, $b, $c] = $form->get('imageOrder');

        $form->set('altTexts', [$a => 'A', $b => 'B', $c => 'C'])
            ->call('sortImages', $c, 0)->call('moveImage', $a, 1)
            ->assertSet('imageOrder', [$c, $b, $a])
            ->call('save')->assertHasNoErrors();

        $this->assertSame(['C', 'B', 'A'], Product::sole()->images->pluck('alt_text')->all());
        $this->assertSame([false, false, true], Product::sole()->images->pluck('is_primary')->all());
    }

    public function test_variant_attributes_of_any_name_are_saved(): void
    {
        $form = $this->filledForm()->set('product_type', 'variable');
        $this->fillVariant($form, 0, ['variant_name' => 'S', 'sku' => 'S', 'size' => 'S']);
        $key = array_key_first($form->get('variants'));
        $form->call('addVariantOption', $key)->call('addVariantOption', $key);
        $option = array_key_first($form->get("variants.{$key}.other"));

        // The second, empty row is ignored; "size" has its own field.
        $form->set("variants.{$key}.other.{$option}.name", 'Size')->set("variants.{$key}.other.{$option}.value", 'L')
            ->call('save')->assertHasErrors("variants.{$key}.other")
            ->set("variants.{$key}.other.{$option}.name", 'Finish')
            ->call('save')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(['size' => 'S', 'Finish' => 'L'], Product::sole()->variants()->sole()->attributes);
    }

    public function test_variants_only_show_for_a_variable_product(): void
    {
        $this->filledForm()->assertDontSee('Add variant')
            ->set('product_type', 'variable')->assertSee('Add variant')
            ->set('product_type', 'grouped')->call('save')->assertHasErrors('product_type');
    }
}
