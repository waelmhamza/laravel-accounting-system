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
        Schema::create('difference_bonds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('code')->unique();
            $table->date('date');
            $table->decimal('old_price',17, 3)->nullable();
            $table->decimal('current_price',17, 3)->nullable();
            $table->decimal('percentage',17, 3)->nullable();
            $table->decimal('current_customer_balance', 17, 3)->nullable();
            $table->decimal('new_customer_balance', 17, 3)->nullable();
            $table->decimal('balance_difference', 17, 3)->nullable();
            $table->string('pdf_path')->nullable();

            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('currency_id');
            $table->unsignedBigInteger('created_by');
            $table->json('update_history')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('customer_id')->references('id')->on('customers')->onDelete('restrict');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');

            $table->index('date');
            $table->index('balance_difference');

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('difference_bonds');
    }
};
