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
        Schema::create('user_money_transfer_bonds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('code');
            $table->date('date');
            $table->string('note', 1000)->nullable();
            $table->decimal('amount', 17, 3);
            $table->string('amount_name');
            $table->string('pdf_path')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('sale_invoice_id');
            $table->unsignedBigInteger('box_id');
            $table->unsignedBigInteger('created_by');
            $table->json('update_history')->nullable();
            $table->softDeletes();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('restrict');
            $table->foreign('sale_invoice_id')->references('id')->on('sale_invoices')->onDelete('restrict');
            $table->foreign('box_id')->references('id')->on('boxes')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');
            $table->timestamps();

            $table->index('date');
            $table->index('amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_money_transfer_bonds');
    }
};
