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
        Schema::create('return_purchase_invoice_files', function (Blueprint $table) {
            $table->id();
            $table->string('file');
            $table->enum('type', [1, 2, 3]);
            $table->unsignedBigInteger('return_purchase_invoice_id')->nullable();
            $table->timestamps();

            $table->foreign('return_purchase_invoice_id')->references('id')->on('return_purchase_invoices')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('return_purchase_invoice_files');
    }
};
