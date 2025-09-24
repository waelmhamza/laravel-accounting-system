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
        Schema::create('invoices_exchanges', function (Blueprint $table) {
            $table->id();
            $table->string('invoicesable_type');
            $table->unsignedBigInteger('invoicesable_id');

            $table->unsignedBigInteger('currency_id');
            $table->decimal('exchange', 23, 9);
            $table->foreign('currency_id')->references('id')->on('currencies');
            $table->timestamps();
            
            $table->index('exchange');

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices_exchanges');
    }
};
