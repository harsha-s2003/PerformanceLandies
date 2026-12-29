<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a product belong to several categories and subcategories. The single
 * category_id / subcategory_id columns are copied into the link tables and
 * then removed, so each assignment is stored in one place only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('category')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['category_id', 'product_id']);
        });

        Schema::create('category_subcategory_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subcategory_id')->constrained('category_subcategory')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['subcategory_id', 'product_id'], 'subcategory_product_unique');
        });

        foreach (['category_product' => 'category_id', 'category_subcategory_product' => 'subcategory_id'] as $pivot => $column) {
            DB::table($pivot)->insertUsing(
                [$column, 'product_id', 'created_at', 'updated_at'],
                DB::table('products')->whereNotNull($column)->select($column, 'id', 'created_at', 'updated_at'),
            );
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
            $table->dropConstrainedForeignId('subcategory_id');
        });
    }

    /**
     * Only one category and subcategory per product fit in the old columns.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->constrained('category')->restrictOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained('category_subcategory')->restrictOnDelete();
        });

        foreach (['category_product' => 'category_id', 'category_subcategory_product' => 'subcategory_id'] as $pivot => $column) {
            foreach (DB::table($pivot)->orderByDesc('id')->get() as $link) {
                DB::table('products')->where('id', $link->product_id)->update([$column => $link->{$column}]);
            }

            Schema::drop($pivot);
        }
    }
};
