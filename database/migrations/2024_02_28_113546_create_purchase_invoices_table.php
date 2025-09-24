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
        Schema::create('purchase_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('code')->unique();
            $table->date('date');
            $table->enum('status',[1, 2, 4]);
            $table->enum('type',[1, 2]); // (1 => داخلية) , (2 => خارجية)
            $table->decimal('stock_exchange', 17, 3)->nullable();
            $table->string('delivery_place')->nullable();
            $table->string('shipping_office')->nullable();
            $table->string('note', 1000)->nullable();
            $table->decimal('percent_discount')->nullable();
            $table->decimal('const_discount')->nullable();
            $table->decimal('total_net_price', 17, 3);
            $table->string('total_net_price_name')->nullable();
            $table->string('pdf_path')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('box_id')->nullable();
            $table->unsignedBigInteger('price_type_id');
            $table->unsignedBigInteger('currency_id');
            $table->unsignedBigInteger('storehouse_id');
            $table->unsignedBigInteger('tathbeet_id')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->json('update_history')->nullable();
            $table->boolean('is_finished')->default(false);

            $table->softDeletes();

            $table->foreign('customer_id')->references('id')->on('customers')->onDelete('restrict');
            $table->foreign('supplier_id')->references('id')->on('suppliers')->onDelete('restrict');
            $table->foreign('box_id')->references('id')->on('boxes')->onDelete('restrict');
            $table->foreign('price_type_id')->references('id')->on('price_types')->onDelete('restrict');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->foreign('storehouse_id')->references('id')->on('storehouses')->onDelete('restrict');
            $table->foreign('tathbeet_id')->references('id')->on('tathbeets')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');

            $table->index('date');
            $table->index('status');
            $table->index('type');
            $table->index('percent_discount');
            $table->index('const_discount');
            $table->index('total_net_price');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_invoices');
    }
};
