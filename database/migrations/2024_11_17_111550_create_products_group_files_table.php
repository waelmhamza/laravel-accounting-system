<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('products_group_files', function (Blueprint $table) {
            $table->id();
            $table->string('file');
            $table->enum('type', [1, 2, 3]);
            $table->unsignedBigInteger('products_group_id')->nullable();
            $table->timestamps();

            $table->foreign('products_group_id')->references('id')->on('products_groups')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products_group_files');
    }
};
