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
        Schema::create('bank_money_transfer_bonds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('code')->unique();
            $table->date('date');
            $table->string('recipient');

            $table->decimal('amount', 17, 3);
            $table->string('amount_name');
            $table->unsignedBigInteger('from_box_id');
            $table->unsignedBigInteger('to_box_id');
            $table->string('pdf_path')->nullable();

            $table->unsignedBigInteger('created_by');
            $table->json('update_history')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('from_box_id')->references('id')->on('boxes');
            $table->foreign('to_box_id')->references('id')->on('boxes');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bank_money_transfer_bonds');
    }
};
