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
        Schema::create('offer_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('code');
            $table->date('date');
            $table->string('delivery_term');
            $table->string('customer_name');
            $table->string('delivery_place');
            $table->decimal('percent_discount')->nullable();
            $table->decimal('const_discount')->nullable();
            $table->decimal('total_net_price', 17, 3);
            $table->string('total_net_price_name')->nullable();
            $table->enum('status', [1, 2]);
            $table->string('validity');
            $table->string('bakrat')->nullable();
            $table->string('note', 1000)->nullable();
            $table->unsignedBigInteger('price_type_id');
            $table->unsignedBigInteger('currency_id');
            $table->unsignedBigInteger('created_by');
            $table->json('update_history')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('price_type_id')->references('id')->on('price_types')->onDelete('restrict');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');

            $table->index('date');
            $table->index('status');
            $table->index('percent_discount');
            $table->index('const_discount');
            $table->index('total_net_price');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('offer_prices');
    }
};
