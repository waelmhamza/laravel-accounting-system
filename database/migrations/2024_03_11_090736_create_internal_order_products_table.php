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
        Schema::create('internal_order_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('internal_order_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 17, 3);
            $table->string('note', 1000)->nullable();
            $table->foreign('internal_order_id')->references('id')->on('internal_orders')->onDelete('cascade');
            $table->foreign('product_id')->references('id')->on('products');
            $table->timestamps();

            $table->index('quantity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('internal_order_products');
    }
};
