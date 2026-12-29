<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the columns needed to hold the WooCommerce product export, and widens
 * prices and sizes so imported values are not rounded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('sku', 100)->nullable()->change();
            $table->enum('product_type', ['simple', 'variable', 'grouped', 'external'])->default('simple')->change();
            $table->decimal('regular_price', 14, 5)->nullable()->change();
            $table->decimal('sale_price', 14, 5)->nullable()->change();
            $table->decimal('cost_price', 14, 5)->nullable()->change();

            foreach (['weight', 'length', 'width', 'height'] as $column) {
                $table->decimal($column, 12, 4)->nullable()->change();
            }
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('source_wc_id')->nullable()->unique()->after('id');
            $table->string('gtin', 100)->nullable()->after('sku');
            $table->string('mpn', 100)->nullable()->after('gtin');
            $table->boolean('is_virtual')->default(false)->after('product_type');
            $table->boolean('is_downloadable')->default(false)->after('is_virtual');
            $table->boolean('published')->default(true)->index()->after('is_downloadable');
            $table->string('catalog_visibility', 30)->default('visible')->after('is_featured');
            $table->dateTime('sale_price_starts_at')->nullable()->after('sale_price');
            $table->dateTime('sale_price_ends_at')->nullable()->after('sale_price_starts_at');
            $table->string('tax_status', 30)->default('taxable')->after('cost_price');
            $table->string('tax_class', 100)->nullable()->after('tax_status');
            $table->boolean('allow_customer_reviews')->default(true)->after('height');
            $table->text('purchase_note')->nullable()->after('allow_customer_reviews');
            $table->string('shipping_class', 100)->nullable()->after('purchase_note');
            $table->integer('download_limit')->nullable()->after('shipping_class');
            $table->integer('download_expiry_days')->nullable()->after('download_limit');
            $table->unsignedBigInteger('parent_source_wc_id')->nullable()->after('download_expiry_days');
            $table->json('grouped_products')->nullable()->after('parent_source_wc_id');
            $table->json('upsells')->nullable()->after('grouped_products');
            $table->json('cross_sells')->nullable()->after('upsells');
            $table->text('external_url')->nullable()->after('cross_sells');
            $table->string('button_text')->nullable()->after('external_url');
            $table->integer('position')->default(0)->after('button_text');
            $table->string('commodity_code', 100)->nullable()->after('position');
            $table->string('country_of_origin', 100)->nullable()->after('commodity_code');
            $table->text('customs_description')->nullable()->after('country_of_origin');
        });
    }

    /**
     * Drops the added columns. SKU, price and type stay as wide as they are:
     * narrowing them again could fail on, or round, real data.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['source_wc_id']);
            $table->dropIndex(['published']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'source_wc_id', 'gtin', 'mpn', 'is_virtual', 'is_downloadable', 'published', 'catalog_visibility',
                'sale_price_starts_at', 'sale_price_ends_at', 'tax_status', 'tax_class', 'allow_customer_reviews',
                'purchase_note', 'shipping_class', 'download_limit', 'download_expiry_days', 'parent_source_wc_id',
                'grouped_products', 'upsells', 'cross_sells', 'external_url', 'button_text', 'position',
                'commodity_code', 'country_of_origin', 'customs_description',
            ]);
        });
    }
};
