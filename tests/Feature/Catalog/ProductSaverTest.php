<?php

namespace Tests\Feature\Catalog;

use App\Models\Brand;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductMultiimage;
use App\Models\ProductVariant;
use App\Services\ProductSaver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class ProductSaverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /**
     * @return array<string, mixed>
     */
    private function data(): array
    {
        return ['name' => 'Rack', 'slug' => 'rack', 'sku' => 'RACK', 'regular_price' => '500', 'product_type' => 'variable'];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(?int $id = null, string $sku = 'S'): array
    {
        return ['id' => $id, 'variant_name' => 'Small', 'sku' => $sku, 'attributes' => ['size' => 'Small'], 'regular_price' => null, 'sale_price' => null, 'status' => true];
    }

    /**
     * @return array<string, mixed>
     */
    private function newImage(): array
    {
        return ['new1' => UploadedFile::fake()->image('a.jpg')];
    }

    public function test_failed_create_rolls_back_every_row_and_deletes_the_uploads(): void
    {
        $filesDuringSave = null;
        ProductVariant::creating(function () use (&$filesDuringSave) {
            $filesDuringSave = count(Storage::disk('public')->files('products'));

            throw new RuntimeException('Database failed');
        });

        try {
            app(ProductSaver::class)->save(null, $this->data(), ['images' => ['new' => $this->newImage()], 'brands' => [['id' => null, 'name' => 'NALA']], 'variants' => ['rows' => [$this->row()]]]);
            $this->fail('The save should have failed.');
        } catch (RuntimeException $e) {
            $this->assertSame('Database failed', $e->getMessage());
        }

        $this->assertSame(1, $filesDuringSave);
        $this->assertSame([0, 0, 0, 0, 0], [
            Product::withTrashed()->count(), ProductMultiimage::count(), ProductVariant::count(), Inventory::count(), Brand::count(),
        ]);
        $this->assertSame([], Storage::disk('public')->files('products'));
    }

    public function test_failed_update_keeps_old_images_and_values(): void
    {
        $saver = app(ProductSaver::class);
        $product = $saver->save(null, $this->data(), ['images' => ['new' => $this->newImage()]]);
        $old = $product->images()->sole();

        ProductVariant::creating(fn () => throw new RuntimeException('Database failed'));

        try {
            $saver->save($product, ['name' => 'Changed'], ['images' => ['new' => $this->newImage(), 'removed' => [$old->id]], 'variants' => ['rows' => [$this->row()]]]);
            $this->fail('The save should have failed.');
        } catch (RuntimeException) {
        }

        $this->assertSame('Rack', $product->fresh()->name);
        $this->assertTrue($product->images()->sole()->is($old));
        $this->assertSame([$old->image_path], Storage::disk('public')->files('products'));
    }

    public function test_images_and_variants_of_other_products_cannot_be_touched(): void
    {
        $saver = app(ProductSaver::class);
        $other = $saver->save(null, $this->data(), ['images' => ['new' => $this->newImage()], 'brands' => [['id' => null, 'name' => 'NALA']], 'variants' => ['rows' => [$this->row()]]]);
        $mine = $saver->save(null, ['slug' => 'mine', 'sku' => 'MINE'] + $this->data());

        $saver->save($mine, [], ['images' => ['removed' => $other->images()->pluck('id')->all()], 'variants' => ['removed' => $other->variants()->pluck('id')->all()]]);
        $this->assertSame([1, 1], [$other->images()->count(), $other->variants()->count()]);

        $this->expectException(ValidationException::class);
        $saver->save($mine, [], ['variants' => ['rows' => [$this->row($other->variants()->sole()->id, 'STOLEN')]]]);
    }
}
