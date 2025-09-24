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
        Schema::create('products_group_products', function (Blueprint $table) {
            $table->id();
            $table->decimal('quantity', 17, 3);
            $table->string('note')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('products_group_id');

            $table->foreign('product_id')->references('id')->on('products')->onDelete('restrict');
            $table->foreign('products_group_id')->references('id')->on('products_groups')->onDelete('cascade');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products_group_products');
    }
};
