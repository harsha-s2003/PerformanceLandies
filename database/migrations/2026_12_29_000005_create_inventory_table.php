<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();

            // Null = stock of the product itself.
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();

            $table->boolean('manage_stock')->default(false);
            $table->integer('stock_quantity')->nullable();
            $table->enum('stock_status', ['in_stock', 'out_of_stock'])->default('in_stock');
            $table->integer('low_stock_threshold')->nullable();
            $table->boolean('backorders_allowed')->default(false);
            $table->boolean('sold_individually')->default(false);
            $table->timestamps();

            $table->unique(['product_id', 'product_variant_id']);
            $table->index('stock_status');
        });

        // Every existing product gets its product-level row.
        DB::table('inventory')->insertUsing(
            ['product_id', 'created_at', 'updated_at'],
            DB::table('products')->select('id', 'created_at', 'updated_at'),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory');
    }
};
