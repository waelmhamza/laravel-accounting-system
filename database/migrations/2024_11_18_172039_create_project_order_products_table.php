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
        Schema::create('project_order_products', function (Blueprint $table) {
            $table->id();
            $table->decimal('quantity', 17, 3);
            $table->string('note')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('project_order_id');

            $table->foreign('product_id')->references('id')->on('products')->onDelete('restrict');
            $table->foreign('project_order_id')->references('id')->on('project_orders')->onDelete('cascade');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('project_order_products');
    }
};
