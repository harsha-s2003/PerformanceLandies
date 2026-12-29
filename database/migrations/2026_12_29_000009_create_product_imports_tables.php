<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per uploaded file: the import history.
        Schema::create('product_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_name');
            $table->string('file_path');
            $table->char('file_hash', 64)->index();
            $table->string('mode', 20);
            $table->boolean('create_missing')->default(true);
            $table->boolean('clear_blanks')->default(false);
            $table->string('status', 20)->default('reading')->index();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('checked_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('created_products')->default(0);
            $table->unsignedInteger('updated_products')->default(0);
            $table->unsignedInteger('pictures_total')->default(0);
            $table->unsignedInteger('pictures_done')->default(0);
            $table->unsignedInteger('pictures_failed')->default(0);
            $table->json('summary')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        // One row per row of the file, for the preview and the error report.
        Schema::create('product_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_import_id')->constrained('product_imports')->cascadeOnDelete();
            $table->string('sheet', 20);
            $table->unsignedInteger('row_number');

            // The product SKU, and the variant SKU or attribute name on the
            // other two sheets. Text from the file, so longer than allowed.
            $table->string('sku')->nullable();
            $table->string('item')->nullable();
            $table->string('name')->nullable();

            $table->string('action', 10)->nullable();
            $table->string('status', 10)->default('pending');
            $table->json('raw')->nullable();
            $table->json('errors')->nullable();
            $table->json('warnings')->nullable();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->timestamps();

            $table->unique(['product_import_id', 'sheet', 'row_number']);
            $table->index(['product_import_id', 'status']);
            $table->index(['product_import_id', 'sku']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_import_rows');
        Schema::dropIfExists('product_imports');
    }
};
