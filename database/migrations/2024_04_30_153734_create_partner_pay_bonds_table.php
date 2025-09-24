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
        Schema::create('partner_pay_bonds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('code');
            $table->date('date');
            $table->string('details')->nullable();
            $table->decimal('amount', 17, 3);
            $table->string('amount_name');

            $table->unsignedBigInteger('partner_id');
            $table->unsignedBigInteger('box_id');
            $table->unsignedBigInteger('currency_id');
            $table->unsignedBigInteger('created_by');
            $table->json('update_history')->nullable();
            $table->string('pdf_path')->nullable();


            $table->foreign('partner_id')->references('id')->on('partners')->onDelete('restrict');
            $table->foreign('box_id')->references('id')->on('boxes')->onDelete('restrict');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');

            $table->softDeletes();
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
        Schema::dropIfExists('partner_pay_bonds');
    }
};
