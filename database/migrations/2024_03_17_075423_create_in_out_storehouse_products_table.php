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
        Schema::create('in_out_storehouse_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('in_out_storehouse_id');
            $table->foreign('in_out_storehouse_id')->references('id')->on('in_out_storehouses')->onDelete('cascade');
            $table->unsignedBigInteger('product_id');
            $table->foreign('product_id')->references('id')->on('products');
            $table->decimal('quantity', 17, 3);
            $table->string('note', 1000)->nullable();
            
            $table->timestamps();

            $table->index('quantity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('in_out_storehouse_products');
    }
};
