<?php

namespace App\Services\ProductImport;

use App\Models\ProductImportRow;

/**
 * The columns of the product file: one definition shared by the template,
 * the export and the import.
 *
 * Each column: [header, other accepted headers (WooCommerce's), help text].
 */
class ProductColumns
{
    private const LIST = 'Separate with commas. Write \\, for a comma inside a name.';

    private const YES_NO = 'Yes or No.';

    public const PRODUCTS = [
        'name' => ['Product Name', ['Name'], 'Required for a new product.'],
        'slug' => ['Slug', [], 'Web address name, like roof-rack-kit. Made from the name when empty.'],
        'sku' => ['SKU', [], 'Required. Products are matched by SKU, so it must be different for every product.'],
        'gtin' => ['GTIN / UPC / EAN', ['GTIN, UPC, EAN, or ISBN'], 'Barcode number.'],
        'mpn' => ['MPN', [], 'Manufacturer part number.'],
        'product_type' => ['Product Type', ['Type'], 'simple, variable, grouped or external. A new product is simple when empty.'],
        'published' => ['Published Status', ['Published'], self::YES_NO.' No keeps it hidden from the shop.'],
        'is_featured' => ['Featured Status', ['Is featured?'], self::YES_NO],
        'categories' => ['Categories', [], 'Main category, or Main > Sub. '.self::LIST.' Example: RACKS, LANDROVER > ENGINE'],
        'short_description' => ['Short Description', [], ''],
        'description' => ['Description', [], 'Excel allows 32,767 letters in a cell. Longer text continues in the "Description 2" columns.'],
        'regular_price' => ['Regular Price', [], 'Number only, up to 5 decimals. Required for a published simple product.'],
        'sale_price' => ['Sale Price', [], 'Not higher than the regular price.'],
        'sale_price_starts_at' => ['Sale Start Date', ['Date sale price starts'], 'Date like 2027-01-31 or 2027-01-31 18:30.'],
        'sale_price_ends_at' => ['Sale End Date', ['Date sale price ends'], 'Date like 2027-01-31 or 2027-01-31 18:30.'],
        'cost_price' => ['Cost Price', [], 'What you pay for it.'],
        'tax_status' => ['Tax Status', [], 'taxable, shipping or none.'],
        'tax_class' => ['Tax Class', [], 'Leave empty for the standard rate.'],
        'images' => ['Images', [], 'Links to pictures, or file names in the import-images folder, in the order to show them. Separate with a comma and a space. This is the full list: a picture you leave out is removed.'],
        'image_alt_texts' => ['Image Alt Texts', [], 'One for each picture, in the same order, separated by |.'],
        'main_image' => ['Main Image Number', [], 'Which picture is the main one. The first (1) when empty.'],
        'attr:PL-CATEGORY' => ['PL-CATEGORY', [], 'Separate several values with |.'],
        'attr:ENGINE' => ['ENGINE', [], 'Separate several values with |. Example: 300Tdi | Td5'],
        'attr:MODEL' => ['MODEL', [], 'Separate several values with |.'],
        'attr:PL-YEAR' => ['PL-YEAR', [], 'Separate several values with |.'],
        'stock_quantity' => ['Stock Quantity', ['Stock'], 'Whole number. Filling it in turns on stock counting.'],
        'stock_status' => ['Stock Status', ['In stock?'], 'In stock, Out of stock or Backorder. Follows the quantity when stock is counted.'],
        'low_stock_threshold' => ['Low Stock Amount', [], 'Whole number.'],
        'backorders_allowed' => ['Backorders', ['Backorders allowed?'], self::YES_NO],
        'weight' => ['Weight (kg)', ['Weight'], ''],
        'length' => ['Length (cm)', ['Length'], ''],
        'width' => ['Width (cm)', ['Width'], ''],
        'height' => ['Height (cm)', ['Height'], ''],
        'shipping_class' => ['Shipping Class', [], ''],
        'brands' => ['Brand', ['Brands'], self::LIST],
        'tags' => ['Tags', [], self::LIST],
        'meta_title' => ['Meta Title', ['Meta: _yoast_wpseo_title', 'Meta: rank_math_title'], ''],
        'meta_description' => ['Meta Description', ['Meta: _yoast_wpseo_metadesc', 'Meta: rank_math_description'], ''],
        'meta_keywords' => ['Meta Keywords', ['Meta: _yoast_wpseo_focuskw', 'Meta: rank_math_focus_keyword'], ''],

        // Everything else a product stores, so that an export loses nothing.
        'manage_stock' => ['Count Stock', [], self::YES_NO],
        'sold_individually' => ['Only One Per Order', ['Sold individually?'], self::YES_NO],
        'status' => ['Active Status', [], self::YES_NO],
        'is_virtual' => ['Virtual', [], self::YES_NO],
        'is_downloadable' => ['Downloadable', [], self::YES_NO],
        'catalog_visibility' => ['Visibility', ['Visibility in catalog'], 'visible, catalog, search or hidden.'],
        'allow_customer_reviews' => ['Allow Reviews', ['Allow customer reviews?'], self::YES_NO],
        'purchase_note' => ['Purchase Note', [], ''],
        'commodity_code' => ['Commodity Code', ['Commodity code (HS code)'], ''],
        'country_of_origin' => ['Country Of Origin', [], ''],
        'customs_description' => ['Customs Description', [], ''],
        'download_limit' => ['Download Limit', [], 'Whole number.'],
        'download_expiry_days' => ['Download Expiry Days', [], 'Whole number.'],
        'grouped_products' => ['Grouped Products', [], 'SKUs. '.self::LIST],
        'upsells' => ['Upsells', [], 'SKUs. '.self::LIST],
        'cross_sells' => ['Cross-sells', [], 'SKUs. '.self::LIST],
        'external_url' => ['External URL', [], 'For an external product.'],
        'button_text' => ['Button Text', [], 'For an external product.'],
        'position' => ['Position', [], 'Whole number.'],
        'source_wc_id' => ['WooCommerce ID', ['ID'], 'The product number in WooCommerce. Leave empty for a new product.'],
        'parent_source_wc_id' => ['Parent WooCommerce ID', ['Parent'], 'Only for products that came from WooCommerce.'],
    ];

    public const VARIANTS = [
        'sku' => ['Product SKU', [], 'Required. The SKU of the variable product this variant belongs to.'],
        'variant_name' => ['Variant Name', [], 'Required for a new variant. Example: Small / Black'],
        'variant_sku' => ['Variant SKU', [], 'Required. Variants are matched by this SKU.'],
        'size' => ['Size', [], ''],
        'color' => ['Color', [], ''],
        'other' => ['Other Attributes', [], 'Name: Value, separated by |. Example: Material: Steel | Finish: Matt'],
        'regular_price' => ['Regular Price', [], 'The product price is used when empty.'],
        'sale_price' => ['Sale Price', [], ''],
        'status' => ['Active Status', [], self::YES_NO],
    ];

    public const ATTRIBUTES = [
        'sku' => ['Product SKU', [], 'Required. The SKU of the product.'],
        'attribute_name' => ['Attribute Name', [], 'Required. PL-CATEGORY, ENGINE, MODEL and PL-YEAR also have their own columns on the Products sheet.'],
        'values' => ['Values', [], 'Separate several values with |.'],
        'is_visible' => ['Visible', [], self::YES_NO],
        'is_global' => ['Global', [], self::YES_NO],
    ];

    /** Added to an error report; ignored when that file is uploaded again. */
    public const REPORT = ['Row Number', 'Error Messages'];

    /** WooCommerce keeps attributes in numbered columns. */
    private const WOO_ATTRIBUTE = '/^attribute (\d+) (name|value\(s\)|visible|global)$/';

    /**
     * @return array<string, array{0: string, 1: array<int, string>, 2: string}>
     */
    public static function for(string $sheet): array
    {
        return match ($sheet) {
            ProductImportRow::PRODUCTS => self::PRODUCTS,
            ProductImportRow::VARIANTS => self::VARIANTS,
            ProductImportRow::ATTRIBUTES => self::ATTRIBUTES,
        };
    }

    /**
     * @return array<int, string>
     */
    public static function headers(string $sheet): array
    {
        return array_column(self::for($sheet), 0);
    }

    public static function header(string $sheet, string $key): string
    {
        return self::for($sheet)[$key][0];
    }

    /**
     * Find the field each header of a file belongs to; null if none.
     *
     * @param  array<int, string>  $headers
     * @return array<string, string|null>
     */
    public static function map(string $sheet, array $headers): array
    {
        $known = [];

        foreach (self::for($sheet) as $key => [$header, $aliases]) {
            foreach ([$header, ...$aliases] as $name) {
                $known[mb_strtolower($name)] = $key;
            }
        }

        $map = [];

        foreach ($headers as $header) {
            $name = mb_strtolower(trim($header));
            $key = $known[$name] ?? null;

            if ($key === null && $sheet === ProductImportRow::PRODUCTS) {
                $key = match (true) {
                    preg_match(self::WOO_ATTRIBUTE, $name, $m) === 1 => "woo:{$m[1]}:".rtrim($m[2], '(s)'),
                    preg_match('/^description (\d+)$/', $name, $m) === 1 => "description:{$m[1]}",
                    default => null,
                };
            }

            // The first of two columns for the same field wins.
            $map[$header] = in_array($key, $map, true) ? null : $key;
        }

        return $map;
    }

    /**
     * Is this a WooCommerce product export rather than our own format?
     *
     * @param  array<int, string>  $headers
     */
    public static function isWooCommerce(array $headers): bool
    {
        return array_diff(['ID', 'Type', 'Name', 'Published'], $headers) === [];
    }
}
