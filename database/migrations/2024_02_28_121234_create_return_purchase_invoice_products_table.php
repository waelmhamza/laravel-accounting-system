<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('return_purchase_invoice_products', function (Blueprint $table) {
            $table->id();
            $table->decimal('price', 17, 3);
            $table->decimal('quantity', 17, 3);
            $table->decimal('percent_discount', 17, 3)->nullable();
            $table->decimal('net_price', 17, 3);
            $table->string('note')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('return_purchase_invoice_id');

            $table->foreign('product_id')->references('id')->on('products')->onDelete('restrict');
            $table->foreign('return_purchase_invoice_id', 'rpi_fk')->references('id')->on('return_purchase_invoices')->onDelete('cascade');
            // $table->foreign('return_purchase_invoice_id')->references('id')->on('return_purchase_invoices')->onDelete('cascade');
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
        Schema::dropIfExists('return_purchase_invoice_products');
    }
};
