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
        Schema::create('tathbeets', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->date('date');
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('category_id');
            $table->decimal('value', 17, 3)->nullable();
            $table->unsignedBigInteger('currency_id');
            $table->integer('quantity')->nullable();
            $table->unsignedBigInteger('unit_id');
            $table->string('discount')->nullable();
            $table->decimal('stockExchange')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->enum('type', [1, 2]);
            $table->string('pdf_path')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->json('update_history')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('supplier_id')->references('id')->on('suppliers');
            $table->foreign('category_id')->references('id')->on('categories');
            $table->foreign('currency_id')->references('id')->on('currencies');
            $table->foreign('unit_id')->references('id')->on('units');
            $table->foreign('customer_id')->references('id')->on('customers');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tathbeets');
    }
};
