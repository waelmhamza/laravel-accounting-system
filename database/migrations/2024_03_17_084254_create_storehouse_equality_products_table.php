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
        Schema::create('storehouse_equality_products', function (Blueprint $table) {
            $table->id();
            $table->decimal('price', 17, 3);
            $table->decimal('quantity', 17, 3);
            $table->decimal('percent_discount', 17, 3)->nullable();
            $table->decimal('net_price', 17, 3);
            $table->string('note', 1000)->nullable();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('storehouse_equality_id');

            $table->foreign('product_id')->references('id')->on('products')->onDelete('restrict');
            $table->foreign('storehouse_equality_id')->references('id')->on('storehouse_equalities')->onDelete('cascade');
            $table->timestamps();

            $table->index('quantity');
            $table->index('net_price');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('storehouse_equality_products');
    }
};
