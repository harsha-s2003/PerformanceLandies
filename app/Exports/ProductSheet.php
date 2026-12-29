<?php

namespace App\Exports;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductImportRow;
use App\Models\ProductMultiimage;
use App\Models\ProductVariant;
use App\Models\Tag;
use App\Services\ProductImport\ProductColumns;
use BackedEnum;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductSheet implements FromGenerator, WithColumnWidths, WithCustomValueBinder, WithHeadings, WithStrictNullComparison, WithStyles, WithTitle
{
    use TypedCells;

    /** An Excel cell holds 32,767 letters; a bit less leaves room for emoji. */
    private const CELL_LETTERS = 30000;

    private const DECIMALS = ['regular_price', 'sale_price', 'cost_price', 'weight', 'length', 'width', 'height'];

    /**
     * @param  Builder<Product>|null  $products
     */
    public function __construct(private string $sheet, private ?Builder $products) {}

    public function title(): string
    {
        return $this->sheet;
    }

    public function headings(): array
    {
        $headers = ProductColumns::headers($this->sheet);

        if ($this->sheet === ProductImportRow::PRODUCTS && $this->products) {
            $length = (int) (clone $this->products)->toBase()->selectRaw('max(length(description)) as letters')->value('letters');

            for ($part = 2; $part <= (int) ceil($length / self::CELL_LETTERS); $part++) {
                $headers[] = "Description {$part}";
            }
        }

        return $headers;
    }

    public function generator(): Generator
    {
        if (! $this->products) {
            return;
        }

        $relations = match ($this->sheet) {
            ProductImportRow::PRODUCTS => ['categories', 'subcategories', 'images', 'productAttributes', 'inventory', 'brands', 'tags'],
            ProductImportRow::VARIANTS => ['variants'],
            ProductImportRow::ATTRIBUTES => ['productAttributes'],
        };

        $query = (clone $this->products)->with($relations);

        if ($this->sheet !== ProductImportRow::PRODUCTS) {
            $query->whereHas($relations[0]);
        }

        foreach ($query->lazyById(200) as $product) {
            yield from match ($this->sheet) {
                ProductImportRow::PRODUCTS => [$this->productRow($product)],
                ProductImportRow::VARIANTS => $product->variants->sortBy('id')->map(fn (ProductVariant $v) => $this->variantRow($product, $v)),
                ProductImportRow::ATTRIBUTES => $product->productAttributes->reject($this->hasOwnColumn(...))->map(fn (ProductAttribute $a) => [
                    $product->sku,
                    $a->attribute_name,
                    $this->bars($a->attribute_values),
                    $this->yesNo($a->is_visible),
                    $this->yesNo($a->is_global),
                ]),
            };
        }
    }

    /**
     * The standard attributes are columns on the Products sheet, unless that
     * would lose something: no values at all, or not visible and global.
     */
    private function hasOwnColumn(ProductAttribute $attribute): bool
    {
        return in_array($attribute->attribute_name, ProductAttribute::STANDARD, true)
            && $attribute->attribute_values && $attribute->is_visible && $attribute->is_global;
    }

    /**
     * @return array<int, string|int|float|null>
     */
    private function productRow(Product $product): array
    {
        $attributes = $product->productAttributes->filter($this->hasOwnColumn(...))->keyBy('attribute_name');
        $description = mb_str_split((string) $product->description, self::CELL_LETTERS);
        $inventory = $product->inventory;
        $row = [];

        foreach (array_keys(ProductColumns::PRODUCTS) as $key) {
            $row[] = match (true) {
                $key === 'categories' => $this->categories($product),
                $key === 'brands', $key === 'tags' => $this->commas($product->{$key}->map(fn (Brand|Tag $term) => $term->name)),
                $key === 'description' => $description[0] ?? null,
                $key === 'images' => $this->commas($product->images->map(fn (ProductMultiimage $image) => $image->original_url ?? $image->url())),
                $key === 'image_alt_texts' => $product->images->contains(fn (ProductMultiimage $i) => (string) $i->alt_text !== '')
                    ? $product->images->map(fn (ProductMultiimage $i) => str_replace('|', '\|', (string) $i->alt_text))->join(' | ')
                    : null,
                $key === 'main_image' => ($main = $product->images->values()->search(fn (ProductMultiimage $i) => $i->is_primary)) === false ? null : $main + 1,
                str_starts_with($key, 'attr:') => $this->bars($attributes->get(substr($key, 5))?->attribute_values),
                $key === 'stock_status' => $inventory?->stock_status->label(),
                in_array($key, ['stock_quantity', 'low_stock_threshold'], true) => $inventory?->{$key},
                in_array($key, ['manage_stock', 'backorders_allowed', 'sold_individually'], true) => $inventory ? $this->yesNo($inventory->{$key}) : null,
                default => $this->plain($key, $product->{$key}),
            };
        }

        return [...$row, ...array_slice($description, 1)];
    }

    /**
     * @return array<int, string|int|float|null>
     */
    private function variantRow(Product $product, ProductVariant $variant): array
    {
        $options = array_map(fn ($value) => is_array($value) ? implode(', ', $value) : (string) $value, $variant->options());
        $other = array_diff_key($options, ['size' => 1, 'color' => 1]);

        return [
            $product->sku,
            $variant->variant_name,
            $variant->sku,
            $options['size'] ?? null,
            $options['color'] ?? null,
            implode(' | ', array_map(fn ($name, $value) => str_replace('|', '\|', "{$name}: {$value}"), array_keys($other), $other)),
            $this->plain('regular_price', $variant->regular_price),
            $this->plain('sale_price', $variant->sale_price),
            $this->yesNo($variant->status),
        ];
    }

    /**
     * "Main > Sub" for each subcategory, and the main categories without one.
     */
    private function categories(Product $product): string
    {
        $subcategories = $product->subcategories->groupBy('category_id');

        return $this->commas($product->categories->flatMap(fn (Category $category) => $subcategories->has($category->id)
            ? $subcategories[$category->id]->map(fn ($subcategory) => "{$category->name} > {$subcategory->name}")
            : [$category->name]));
    }

    private function plain(string $key, mixed $value): string|int|float|null
    {
        return match (true) {
            $value === null => null,
            in_array($key, self::DECIMALS, true) => (float) $value,
            is_bool($value) => $this->yesNo($value),
            is_array($value) => $this->commas(collect($value)),
            $value instanceof BackedEnum => $value->value,
            $value instanceof CarbonInterface => $value->format('Y-m-d H:i:s'),
            default => $value,
        };
    }

    private function yesNo(bool $value): string
    {
        return $value ? 'Yes' : 'No';
    }

    /**
     * @param  Collection<int, string|null>  $values
     */
    private function commas(Collection $values): string
    {
        return $values->filter()->map(fn ($value) => str_replace(',', '\,', (string) $value))->join(', ');
    }

    /**
     * @param  array<int, string>|null  $values
     */
    private function bars(?array $values): string
    {
        return implode(' | ', array_map(fn ($value) => str_replace('|', '\|', (string) $value), $values ?? []));
    }

    public function columnWidths(): array
    {
        $widths = [];

        foreach (ProductColumns::headers($this->sheet) as $i => $header) {
            $widths[Coordinate::stringFromColumnIndex($i + 1)] = max(14, mb_strlen($header) + 4);
        }

        return ['A' => 40] + $widths;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');

        return [1 => ['font' => ['bold' => true]]];
    }
}
