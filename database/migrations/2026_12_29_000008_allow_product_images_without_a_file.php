<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An imported image is saved with its original link first. image_path stays
 * empty until the file itself has been copied or downloaded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_multiimages', function (Blueprint $table) {
            $table->string('image_path', 500)->nullable()->change();
        });
    }

    /**
     * Left as it is: making the column required again would fail on images
     * that are still waiting for their file.
     */
    public function down(): void {}
};
