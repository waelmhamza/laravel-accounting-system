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
        Schema::create('offer_price_products_groups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('offer_price_id');
            $table->unsignedBigInteger('products_group_id');
            $table->timestamps();
            
            $table->foreign('offer_price_id')->references('id')->on('offer_prices')->onDelete('cascade');
            $table->foreign('products_group_id')->references('id')->on('products_groups')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('offer_price_products_groups');
    }
};
