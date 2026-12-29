<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the image and variant tables in line with the approved structure.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_multiimages', function (Blueprint $table) {
            $table->renameColumn('image', 'image_path');
        });
        Schema::table('product_multiimages', function (Blueprint $table) {
            $table->string('image_path', 500)->change();
            $table->text('original_url')->nullable()->after('image_path');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->renameColumn('price', 'regular_price');
        });
        Schema::table('product_variants', function (Blueprint $table) {
            $table->string('sku', 100)->nullable()->change();
            $table->decimal('regular_price', 14, 5)->nullable()->change();
            $table->decimal('sale_price', 14, 5)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('product_multiimages', function (Blueprint $table) {
            $table->dropColumn('original_url');
            $table->renameColumn('image_path', 'image');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->renameColumn('regular_price', 'price');
        });
    }
};
