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
        Schema::create('boxes', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedBigInteger('currency_id');
            $table->boolean('default_for_currency')->default(false);
            $table->unsignedBigInteger('created_by');
            $table->json('update_history')->nullable();
            $table->unsignedBigInteger('bank_id')->nullable();
            $table->unsignedBigInteger('money_transfers_company_id')->nullable();
            $table->timestamps();
            
            $table->foreign('bank_id')->references('id')->on('banks')->onDelete('restrict');
            $table->foreign('money_transfers_company_id')->references('id')->on('money_transfers_companies')->onDelete('restrict');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');

            $table->index('default_for_currency');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('boxes');
    }
};
