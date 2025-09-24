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
        Schema::create('bonds_exchanges', function (Blueprint $table) {
            $table->id();
            $table->string('bondsable_type');
            $table->unsignedBigInteger('bondsable_id');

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
        Schema::dropIfExists('bonds_exchanges');
    }
};
