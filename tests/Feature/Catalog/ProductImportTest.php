<?php

namespace Tests\Feature\Catalog;

use App\Enums\ImportStatus;
use App\Jobs\RunProductImport;
use App\Livewire\Admin\Products\ProductExport;
use App\Livewire\Admin\Products\ProductImportIndex;
use App\Livewire\Admin\Products\ProductImportShow;
use App\Livewire\Admin\Products\ProductIndex;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\User;
use App\Services\ProductImport\ProductColumns;
use App\Services\ProductSaver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    use RefreshDatabase;

    private const WOO = ['ID', 'Type', 'SKU', 'Name', 'Published', 'Is featured?', 'Description', 'In stock?', 'Stock', 'Backorders allowed?', 'Regular price', 'Categories', 'Images', 'Parent', 'Brands', 'Attribute 1 name', 'Attribute 1 value(s)', 'Attribute 1 visible', 'Attribute 1 global'];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        Http::preventStrayRequests();
        config(['catalog.trusted_image_hosts' => ['localhost']]);
        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $sheets  sheet => rows by header
     */
    private function xlsx(array $sheets): UploadedFile
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);

        foreach ($sheets as $title => $rows) {
            $sheet = $book->createSheet()->setTitle($title);
            $headers = array_keys(array_merge(...$rows));

            foreach ([array_combine($headers, $headers), ...$rows] as $r => $row) {
                foreach ($headers as $c => $header) {
                    if (($row[$header] ?? null) !== null) {
                        $sheet->getCell([$c + 1, $r + 1])->setValueExplicit($row[$header], is_string($row[$header]) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
                    }
                }
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'imp');
        (new Xlsx($book))->save($path);
        $contents = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('products.xlsx', $contents);
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     */
    private function wooCsv(array $rows): UploadedFile
    {
        $file = fopen('php://memory', 'w+');
        fwrite($file, "\u{FEFF}");

        foreach ([array_combine(self::WOO, self::WOO), ...$rows] as $row) {
            fputcsv($file, array_map(fn ($h) => $row[$h] ?? '', self::WOO), escape: '');
        }

        rewind($file);

        return UploadedFile::fake()->createWithContent('wc-export.csv', stream_get_contents($file));
    }

    private function check(UploadedFile $file, string $mode = 'upsert', bool $createMissing = true, bool $clearBlanks = false): ProductImport
    {
        Livewire::test(ProductImportIndex::class)
            ->set('file', $file)->set('mode', $mode)->set('createMissing', $createMissing)->set('clearBlanks', $clearBlanks)
            ->call('check')->assertHasNoErrors()->assertRedirect();

        return ProductImport::latest('id')->first();
    }

    private function confirm(ProductImport $import): Testable
    {
        $page = Livewire::test(ProductImportShow::class, ['import' => $import])->call('confirm');
        $import->refresh();

        return $page;
    }

    private function import(UploadedFile $file, string $mode = 'upsert', bool $clearBlanks = false): ProductImport
    {
        $import = $this->check($file, $mode, clearBlanks: $clearBlanks);
        $this->confirm($import);
        $this->assertSame(ImportStatus::Completed, $import->status, (string) $import->error);

        return $import;
    }

    /**
     * @return array<int, array<int, string>> row number => errors
     */
    private function errors(ProductImport $import, string $sheet = 'Products'): array
    {
        return $import->rows()->where('sheet', $sheet)->whereNotNull('errors')->pluck('errors', 'row_number')->all();
    }

    private function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    }

    private function saved(string $sku, array $data = [], array $related = []): Product
    {
        return app(ProductSaver::class)->save(null, $data + ['name' => "Product {$sku}", 'slug' => strtolower($sku), 'sku' => $sku, 'regular_price' => '10'], $related);
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function downloaded(string $url, string $sheet): array
    {
        $path = $this->get($url)->assertOk()->baseResponse->getFile()->getPathname();

        return IOFactory::load($path)->getSheetByName($sheet)->toArray(null, false, false);
    }

    public function test_nothing_is_saved_before_the_admin_confirms(): void
    {
        $import = $this->check($this->xlsx(['Products' => [['Product Name' => 'Rack', 'SKU' => '00123', 'Regular Price' => 99.5, 'Categories' => 'RACKS > ROOF']]]));

        $this->assertSame(ImportStatus::Ready, $import->status);
        $this->assertDatabaseEmpty('products');
        $this->assertDatabaseEmpty('category');

        Livewire::test(ProductImportShow::class, ['import' => $import])->assertSee('00123')->assertSee('RACKS > ROOF')->assertSee('Regular Price');

        $this->confirm($import);
        $this->assertSame('99.50000', Product::where('sku', '00123')->sole()->regular_price);
    }

    public function test_all_sheets_are_saved_to_the_right_places(): void
    {
        Http::fake(['localhost/*' => Http::response($this->png())]);

        $import = $this->import($this->xlsx([
            'Products' => [[
                'Product Name' => 'Tee, black', 'SKU' => 'TEE', 'Product Type' => 'variable', 'Published Status' => 'Yes', 'Featured Status' => 'Yes',
                'Categories' => 'MERCH > SHIRTS, MERCH > SALE\, NEW, CAMPING', 'Regular Price' => 1105.2273, 'Sale Price' => '1,000', 'Sale Start Date' => 46388,
                'Sale End Date' => '2027-02-01', 'Images' => 'http://localhost/a.png, http://localhost/b.png', 'Image Alt Texts' => 'Front | Back', 'Main Image Number' => 2,
                'ENGINE' => '300Tdi | Td5', 'Stock Quantity' => 5, 'Low Stock Amount' => 2, 'Backorders' => 'No', 'Weight (kg)' => 0.25,
                'Brand' => 'NALA GEAR', 'Tags' => 'summer, cotton', 'Meta Title' => 'Tee', 'Upsells' => 'A1, A2',
            ]],
            'Variants' => [
                ['Product SKU' => 'TEE', 'Variant Name' => 'Small', 'Variant SKU' => 'TEE-S', 'Size' => 'S', 'Other Attributes' => 'Fit: Slim', 'Sale Price' => 900],
                ['Product SKU' => 'tee', 'Variant Name' => 'Large', 'Variant SKU' => 'TEE-L', 'Size' => 'L', 'Regular Price' => 20, 'Active Status' => 'No'],
            ],
            'Attributes' => [['Product SKU' => 'TEE', 'Attribute Name' => 'Material', 'Values' => 'Cotton | Wool', 'Global' => 'No']],
        ]));

        $this->assertSame([], $this->errors($import, 'Variants'));
        $product = Product::sole();
        $this->assertSame(['1105.22730', '1000.00000', '2027-01-01', '2027-02-01 23:59:59'], [$product->regular_price, $product->sale_price, $product->sale_price_starts_at->format('Y-m-d'), $product->sale_price_ends_at->format('Y-m-d H:i:s')]);
        $this->assertEqualsCanonicalizing(['MERCH', 'CAMPING'], $product->categories->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['SHIRTS', 'SALE, NEW'], $product->subcategories->pluck('name')->all());
        $this->assertSame(['Front', 'Back'], $product->images->pluck('alt_text')->all());
        $this->assertSame('http://localhost/b.png', $product->primaryImage->original_url);
        $product->images->each(fn ($image) => Storage::disk('public')->assertExists($image->image_path));
        $this->assertSame(['ENGINE' => ['300Tdi', 'Td5'], 'Material' => ['Cotton', 'Wool']], $product->productAttributes->pluck('attribute_values', 'attribute_name')->all());
        $this->assertSame([true, 5, 2], [$product->inventory->manage_stock, $product->inventory->stock_quantity, $product->inventory->low_stock_threshold]);
        $this->assertSame(['TEE-S' => ['size' => 'S', 'Fit' => 'Slim'], 'TEE-L' => ['size' => 'L']], $product->variants->mapWithKeys(fn ($v) => [$v->sku => $v->options()])->all());
        $this->assertFalse($product->variants->firstWhere('sku', 'TEE-L')->status);
        $this->assertSame(['NALA GEAR'], $product->brands->pluck('name')->all());
        $this->assertSame(['A1', 'A2'], $product->upsells);
        $this->assertSame([1, 0, 2], [$import->created_products, $import->updated_products, $import->pictures_done]);
    }

    public function test_every_mistake_is_reported_with_its_row_and_good_rows_still_import(): void
    {
        $this->saved('GONE')->delete();
        $ok = ['Product Name' => 'Good', 'Regular Price' => 10];

        $import = $this->import($this->xlsx([
            'Products' => [
                ['SKU' => 'OK'] + $ok,
                ['SKU' => 'ok'] + $ok,
                ['SKU' => null] + $ok,
                ['SKU' => 'B1', 'Product Name' => null, 'Regular Price' => 'ten', 'Stock Quantity' => 1.5, 'Product Type' => 'bundle', 'Images' => 'http://x.test/file.pdf, missing.jpg', 'Featured Status' => 'maybe', 'Sale End Date' => '31/12/2027'],
                ['SKU' => 'B2', 'Sale Price' => 11] + $ok,
                ['SKU' => 'GONE'] + $ok,
                ['SKU' => 'B3', 'Product Name' => 'No price'],
            ],
            'Variants' => [
                ['Product SKU' => 'OK', 'Variant Name' => 'V', 'Variant SKU' => 'V1'],
                ['Product SKU' => 'NOPE', 'Variant Name' => 'V', 'Variant SKU' => 'V2', 'Regular Price' => 1],
                ['Product SKU' => 'B2', 'Variant Name' => 'V', 'Variant SKU' => 'V3'],
            ],
        ]));

        $errors = $this->errors($import);
        $this->assertSame([3, 4, 5, 6, 7, 8], array_keys($errors));
        $this->assertStringContainsString('row 2', $errors[3][0]);
        $this->assertCount(8, $errors[5]);
        $this->assertStringContainsString('higher', $errors[6][0]);
        $this->assertStringContainsString('deleted product', $errors[7][0]);
        $this->assertSame([2, 3, 4], array_keys($this->errors($import, 'Variants')));
        $this->assertSame(['OK'], Product::pluck('sku')->all());

        // The report has the original values and can be corrected and reused.
        $report = $this->downloaded(route('admin.products.import.report', $import), 'Products');
        $this->assertSame(['Row Number', 'Error Messages', 'SKU', 'Product Name'], array_slice($report[0], 0, 4));
        $this->assertCount(7, $report);
        $this->assertSame([5, 'B1'], [$report[3][0], $report[3][2]]);
        $this->assertContains('31/12/2027', $report[3]);
    }

    public function test_the_mode_decides_which_products_are_touched(): void
    {
        $this->saved('OLD');
        $file = fn (string $name) => $this->xlsx(['Products' => [['SKU' => 'OLD', 'Product Name' => $name, 'Regular Price' => 5], ['SKU' => "NEW-{$name}", 'Product Name' => $name, 'Regular Price' => 5]]]);

        $create = $this->import($file('one'), 'create');
        $this->assertSame(['Product OLD', 'one'], Product::orderBy('id')->pluck('name')->all());
        $this->assertSame(1, $create->counts()['skipped']);

        $this->import($file('two'), 'update');
        $this->assertSame(['two', 'one'], Product::orderBy('id')->pluck('name')->all());

        $this->import($file('three'));
        $this->assertSame(['three', 'one', 'three'], Product::orderBy('id')->pluck('name')->all());
        $this->assertSame(3, Product::count());
    }

    public function test_an_update_only_changes_what_is_in_the_file(): void
    {
        $category = Category::create(['name' => 'RACKS', 'slug' => 'racks']);
        $product = $this->saved('A', ['mpn' => 'M1', 'description' => 'Keep'], [
            'categories' => [$category->id], 'inventory' => ['manage_stock' => true, 'stock_quantity' => 3],
            'attributes' => ['rows' => [['id' => null, 'attribute_name' => 'ENGINE', 'attribute_values' => ['Td5'], 'is_visible' => false, 'is_global' => true]]],
            'brands' => [['id' => null, 'name' => 'Nala']],
        ]);

        $rows = ['Products' => [['SKU' => 'A', 'Regular Price' => 12, 'MPN' => null, 'Brand' => null, 'ENGINE' => 'V8']]];
        $this->import($this->xlsx($rows));
        $product->refresh();

        $this->assertSame(['12.00000', 'M1', 'Keep', 3], [$product->regular_price, $product->mpn, $product->description, $product->inventory->stock_quantity]);
        $this->assertSame([1, 1], [$product->categories()->count(), $product->brands()->count()]);
        $this->assertSame([['V8'], false], [$product->productAttributes->sole()->attribute_values, $product->productAttributes->sole()->is_visible]);

        // Ticked: empty cells delete, columns that are not there still do not.
        $rows['Products'][0]['Regular Price'] = 13;
        $rows['Products'][0]['MPN'] = '';
        $rows['Products'][0]['Brand'] = '';
        $this->import($this->xlsx($rows), clearBlanks: true);
        $product->refresh();
        $this->assertSame([null, 'Keep', 0, 1], [$product->mpn, $product->description, $product->brands()->count(), $product->categories()->count()]);
    }

    public function test_a_woocommerce_csv_is_understood(): void
    {
        Http::fake(['localhost/*' => Http::response('gone', 404)]);

        $import = $this->import($this->wooCsv([
            ['ID' => '10', 'Type' => 'simple', 'SKU' => '007', 'Name' => 'Bracket', 'Published' => '1', 'Description' => '<b>Line 1</b>'."\r".'\nLine 2 C:\\\\new', 'In stock?' => 'backorder', 'Stock' => '0', 'Backorders allowed?' => '1', 'Regular price' => '12.34567', 'Categories' => 'HEIGHT KITS; LANDROVER, LANDROVER > ENGINE', 'Images' => 'http://localhost/a.jpg, http://localhost/b.jpg', 'Attribute 1 name' => 'MODEL', 'Attribute 1 value(s)' => 'DEFENDER | DISCOVERY', 'Attribute 1 visible' => '1', 'Attribute 1 global' => '1'],
            ['ID' => '11', 'Type' => 'simple, virtual', 'SKU' => 'DRAFT', 'Name' => 'Flash', 'Published' => '-1', 'In stock?' => '1'],
            ['ID' => '12', 'Type' => 'variable', 'SKU' => 'TEE', 'Name' => 'Tee', 'Published' => '1'],
            ['ID' => '13', 'Type' => 'variation', 'SKU' => 'TEE-S', 'Name' => 'Tee - S', 'Published' => '1', 'Parent' => 'TEE', 'Regular price' => '5', 'Attribute 1 name' => 'Size', 'Attribute 1 value(s)' => 'S'],
            ['ID' => '14', 'Type' => 'variation', 'SKU' => 'TEE-L', 'Name' => 'Tee - L', 'Published' => '1', 'Parent' => 'id:12', 'Regular price' => '6', 'Attribute 1 name' => 'Size', 'Attribute 1 value(s)' => 'L'],
        ]));

        $this->assertSame([[], []], [$this->errors($import), $this->errors($import, 'Variants')]);
        $product = Product::where('sku', '007')->sole();
        $this->assertSame([10, '12.34567', "<b>Line 1</b>\nLine 2 C:\\new"], [$product->source_wc_id, $product->regular_price, $product->description]);
        $this->assertEqualsCanonicalizing(['HEIGHT KITS', 'LANDROVER'], $product->categories->pluck('name')->all());
        $this->assertSame(['ENGINE'], $product->subcategories->pluck('name')->all());
        $this->assertSame([true, 0, true, 'in_stock'], [$product->inventory->manage_stock, $product->inventory->stock_quantity, $product->inventory->backorders_allowed, $product->inventory->stock_status->value]);
        $this->assertSame(['DEFENDER', 'DISCOVERY'], $product->productAttributes->sole()->attribute_values);

        $draft = Product::where('sku', 'DRAFT')->sole();
        $this->assertSame([false, true, false], [$draft->published, $draft->is_virtual, $draft->inventory->manage_stock]);
        $this->assertSame(['TEE-S' => ['size' => 'S'], 'TEE-L' => ['size' => 'L']], Product::where('sku', 'TEE')->sole()->variants->mapWithKeys(fn ($v) => [$v->sku => $v->options()])->all());

        // The pictures could not be fetched: the links are kept for later.
        $this->assertSame([0, 2, 2], [$import->pictures_done, $import->pictures_failed, $import->missingPictures()->count()]);
        $this->get(route('admin.products.edit', $product))->assertOk()->assertSee('Picture not downloaded yet');
        $this->get(route('admin.products.show', $product))->assertOk();
        $this->get(route('admin.products.index'))->assertOk();

        Storage::disk('local')->put('import-images/a.jpg', $this->png());
        Storage::disk('local')->put('import-images/b.jpg', 'not a picture');
        Livewire::test(ProductImportShow::class, ['import' => $import])->call('getPictures');
        $this->assertSame([1, 1], [$import->refresh()->pictures_done, $import->missingPictures()->count()]);
    }

    public function test_an_export_can_be_imported_again_without_changing_anything(): void
    {
        $category = Category::create(['name' => 'BOXES, BAGS & MORE', 'slug' => 'boxes']);
        $sub = $category->subcategories()->create(['name' => 'Soft', 'slug' => 'soft']);
        $product = $this->saved('00042', [
            'name' => '=1+1', 'gtin' => '4006381333931', 'product_type' => 'variable', 'published' => false, 'is_virtual' => true, 'catalog_visibility' => 'search',
            'description' => str_repeat("Long é \n", 9000), 'sale_price' => '9.12345', 'sale_price_starts_at' => '2027-01-01 08:30:00', 'cost_price' => '0.1', 'weight' => '1.2345',
            'tax_status' => 'none', 'cross_sells' => ['X,1', 'X2'], 'source_wc_id' => 77, 'position' => 3, 'allow_customer_reviews' => false, 'meta_keywords' => 'a, b', 'download_limit' => 4,
        ], [
            'categories' => [$category->id], 'subcategories' => [$sub->id],
            'inventory' => ['manage_stock' => true, 'stock_quantity' => 0, 'backorders_allowed' => true, 'sold_individually' => true, 'low_stock_threshold' => 1],
            'attributes' => ['rows' => [
                ['id' => null, 'attribute_name' => 'ENGINE', 'attribute_values' => ['V8 | petrol', 'Td5'], 'is_visible' => true, 'is_global' => true],
                ['id' => null, 'attribute_name' => 'MODEL', 'attribute_values' => null, 'is_visible' => false, 'is_global' => true],
                ['id' => null, 'attribute_name' => 'Finish', 'attribute_values' => ['Matt'], 'is_visible' => true, 'is_global' => false],
            ]],
            'variants' => ['rows' => [['id' => null, 'variant_name' => 'Small', 'sku' => '0042-S', 'attributes' => ['size' => 'S', 'Fit' => 'A|B: c'], 'regular_price' => null, 'sale_price' => '1.5', 'status' => false]]],
            'images' => ['new' => ['n1' => UploadedFile::fake()->image('one.jpg'), 'n2' => UploadedFile::fake()->image('two.png')], 'alt_texts' => ['n1' => 'One', 'n2' => null], 'order' => ['n1', 'n2'], 'primary' => 'n2'],
            'brands' => [['id' => null, 'name' => 'Nala, Inc']], 'tags' => [['id' => null, 'name' => 'new']],
        ]);

        $snapshot = fn () => $this->normalize(Product::with(['categories', 'subcategories', 'images', 'productAttributes', 'inventory', 'variants', 'brands', 'tags'])->findOrFail($product->id)->toArray());
        $before = $snapshot();

        $export = $this->get(route('admin.products.export.download'))->assertOk()->baseResponse->getFile()->getPathname();
        $file = fn () => UploadedFile::fake()->createWithContent('export.xlsx', file_get_contents($export));

        $import = $this->import($file(), 'update');
        $this->assertSame([[], 1, 0], [$this->errors($import), $import->updated_products, $import->pictures_total]);
        $this->assertSame($before, $snapshot());

        // Into an empty store, everything comes back as well.
        $files = Storage::disk('public')->files('products');
        $product->variants()->delete();
        $product->forceDelete();
        Livewire::test(ProductImportIndex::class)->set('file', $file())->call('check')->assertHasErrors('again')->set('again', true)->call('check')->assertRedirect();
        $this->confirm($second = ProductImport::latest('id')->first());
        $this->assertSame([[], []], [$this->errors($second), $this->errors($second, 'Variants')]);

        $copy = Product::where('sku', '00042')->with('images', 'variants', 'productAttributes')->sole();
        $this->assertSame([$before['name'], $before['description'], 1, 3], [$copy->name, $copy->description, $copy->variants->count(), $copy->productAttributes->count()]);
        $this->assertSame([2, count($files) + 2], [$second->pictures_done, count(Storage::disk('public')->files('products'))]);
    }

    private function normalize(array $values): array
    {
        unset($values['updated_at']);

        return array_map(fn ($value) => is_array($value) ? $this->normalize($value) : $value, $values);
    }

    public function test_the_export_can_be_narrowed_down(): void
    {
        $brand = ['brands' => [['id' => null, 'name' => 'Nala']]];
        $a = $this->saved('A', [], $brand);
        $this->saved('B', ['published' => false]);
        $c = $this->saved('C', ['product_type' => 'grouped']);
        $skus = fn (array $query) => array_column(array_slice($this->downloaded(route('admin.products.export.download', $query), 'Products'), 1), array_search('sku', array_keys(ProductColumns::PRODUCTS), true));

        $this->assertSame(['A', 'B', 'C'], $skus([]));
        $this->assertSame(['A'], $skus(['brand' => Brand::sole()->id]));
        $this->assertSame(['B'], $skus(['status' => 'draft']));
        $this->assertSame(['C'], $skus(['type' => 'grouped']));
        $this->assertSame(['A', 'C'], $skus(['ids' => "{$a->id},{$c->id}"]));
        $this->get(route('admin.products.export.download', ['ids' => '1;drop']))->assertRedirect();

        Livewire::test(ProductExport::class)->assertSee('Export 3 products')->set('status', 'draft')->assertSee('Export 1 product');
        Livewire::test(ProductIndex::class)->set('selected', [(string) $a->id])->set('bulkAction', 'export')->call('applyBulkAction')
            ->assertRedirect(route('admin.products.export.download', ['ids' => $a->id]));

        $template = $this->downloaded(route('admin.products.import.template'), 'Products');
        $this->assertSame([ProductColumns::headers('Products')], $template);
    }

    public function test_bad_files_are_refused(): void
    {
        $page = Livewire::test(ProductImportIndex::class)->call('check')->assertHasErrors(['file' => 'required']);
        $page->set('file', UploadedFile::fake()->createWithContent('a.php', '<?php'))->assertHasErrors('file');

        foreach (['PK'.chr(3).chr(4).'junk', "a\0b", '', "Name,Price\nX,1", "SKU,Product Name\n"] as $i => $contents) {
            $import = $this->check(UploadedFile::fake()->createWithContent("f{$i}.csv", $contents.($i ? '' : ' ')));
            $this->assertSame(ImportStatus::Failed, $import->status, "file {$i}");
            $this->assertStringNotContainsString('system error', $import->error, "file {$i}");
            $this->get(route('admin.products.import.show', $import))->assertOk();
        }
    }

    public function test_unknown_names_are_errors_when_they_may_not_be_created(): void
    {
        $import = $this->check($this->xlsx(['Products' => [['SKU' => 'A', 'Product Name' => 'A', 'Regular Price' => 1, 'Categories' => 'X > Y', 'Tags' => 'z']]]), createMissing: false);

        $this->assertCount(3, $this->errors($import)[2]);
        $this->confirm($import)->assertSee('nothing to import');
        $this->assertDatabaseEmpty('products');
    }

    public function test_a_failed_product_leaves_nothing_behind(): void
    {
        $import = $this->check($this->xlsx([
            'Products' => [['SKU' => 'A', 'Product Name' => 'A', 'Slug' => 'same', 'Regular Price' => 1], ['SKU' => 'B', 'Product Name' => 'B', 'Slug' => 'same', 'Regular Price' => 1], ['SKU' => 'C', 'Product Name' => 'C', 'Product Type' => 'variable', 'Regular Price' => 1]],
            'Variants' => [['Product SKU' => 'C', 'Variant Name' => 'V', 'Variant SKU' => 'V1']],
        ]));
        $this->saved('OTHER', ['product_type' => 'variable'], ['variants' => ['rows' => [['id' => null, 'variant_name' => 'V', 'sku' => 'V1', 'attributes' => null, 'regular_price' => 1, 'sale_price' => null, 'status' => true]]]]);
        $this->confirm($import);

        $this->assertSame(['A', 'OTHER'], Product::orderBy('sku')->pluck('sku')->all());
        $this->assertSame([1, 3], [$import->counts()['imported'], $import->counts()['failed']]);
        $this->assertStringContainsString('already used', $import->rows()->where('sku', 'B')->sole()->errors[0]);
    }

    public function test_pictures_are_never_taken_from_inside_the_network(): void
    {
        Http::fake();
        $this->import($this->xlsx(['Products' => [['SKU' => 'A', 'Product Name' => 'A', 'Regular Price' => 1, 'Images' => 'http://127.0.0.1/a.png, http://192.168.1.1/a.png, http://169.254.169.254/a.png']]]));

        Http::assertNothingSent();
        $this->assertStringContainsString('private network', array_key_first(ProductImport::sole()->summary['picture_errors']));
    }

    public function test_an_import_can_be_cancelled_and_never_starts_twice(): void
    {
        $file = $this->xlsx(['Products' => [['SKU' => 'A', 'Product Name' => 'A', 'Regular Price' => 1]]]);
        $import = $this->check($file);

        Livewire::test(ProductImportIndex::class)->set('file', $file)->call('check')->assertRedirect(route('admin.products.import.show', $import));

        Queue::fake();
        Livewire::test(ProductImportShow::class, ['import' => $import])->call('confirm')->call('confirm')->call('cancel')->call('confirm');
        Queue::assertPushed(RunProductImport::class, 1);

        app()->call([new RunProductImport($import->id), 'handle']);
        $this->assertDatabaseEmpty('products');
        $this->assertSame(ImportStatus::Cancelled, $import->refresh()->status);
    }

    public function test_an_interrupted_import_can_go_on(): void
    {
        $import = $this->check($this->xlsx(['Products' => [['SKU' => 'A', 'Product Name' => 'A', 'Regular Price' => 1]]]));
        $import->update(['status' => ImportStatus::Importing]);
        (new RunProductImport($import->id))->failed(new \RuntimeException('secret detail'));

        $page = Livewire::test(ProductImportShow::class, ['import' => $import->refresh()])->assertSee('system error')->assertDontSee('secret detail');
        $page->call('continue');
        $this->assertSame([ImportStatus::Completed, 1], [$import->refresh()->status, Product::count()]);
    }

    public function test_customers_and_guests_have_no_access(): void
    {
        $import = $this->check($this->xlsx(['Products' => [['SKU' => 'A', 'Product Name' => 'A', 'Regular Price' => 1]]]));
        $urls = [route('admin.products.import'), route('admin.products.import.show', $import), route('admin.products.import.report', $import), route('admin.products.import.template'), route('admin.products.export'), route('admin.products.export.download')];

        $this->actingAs(User::factory()->create());
        array_map(fn (string $url) => $this->get($url)->assertForbidden(), $urls);

        auth()->logout();
        array_map(fn (string $url) => $this->get($url)->assertRedirect(route('login')), $urls);
    }
}
