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
        Schema::create('first_term_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('code')->unique();
            $table->date('date');
            $table->string('note', 1000)->nullable();
            $table->decimal('percent_discount')->nullable();
            $table->decimal('const_discount')->nullable();
            $table->decimal('total_net_price', 17, 3);
            $table->string('total_net_price_name')->nullable();
            $table->string('pdf_path')->nullable();
            $table->unsignedBigInteger('currency_id');
            $table->unsignedBigInteger('storehouse_id');
            $table->unsignedBigInteger('created_by');
            $table->json('update_history')->nullable();
            $table->softDeletes();

            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->foreign('storehouse_id')->references('id')->on('storehouses')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');

            $table->timestamps();

            $table->index('date');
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
        Schema::dropIfExists('first_term_invoices');
    }
};
