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
        Schema::create('money_transfer_bonds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('code')->unique();
            $table->date('date');
            $table->string('recipient');

            $table->unsignedBigInteger('box_id_external');
            $table->decimal('external_amount', 17, 3);
            $table->string('amount_name_external');
            $table->unsignedBigInteger('currency_id_external');

            $table->unsignedBigInteger('box_id_incoming');
            $table->decimal('incoming_amount', 17, 3);
            $table->string('amount_name_incoming');
            $table->unsignedBigInteger('currency_id_incoming');

            $table->string('pdf_path')->nullable();

            $table->unsignedBigInteger('created_by');
            $table->json('update_history')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('box_id_external')->references('id')->on('boxes');
            $table->foreign('currency_id_external')->references('id')->on('currencies');
            $table->foreign('box_id_incoming')->references('id')->on('boxes');
            $table->foreign('currency_id_incoming')->references('id')->on('currencies');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('money_transfer_bonds');
    }
};
