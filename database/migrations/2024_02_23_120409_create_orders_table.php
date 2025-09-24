<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up()
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->date('date');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('supplier_id');
            $table->string('delivery_place')->nullable();
            $table->string('shipping_office')->nullable();
            $table->string('note', 1000)->nullable();
            $table->string('pdf_path')->nullable();
            $table->boolean('checked')->default(0);
            $table->boolean('check_whatsapp')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->json('update_history')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('customer_id')->references('id')->on('customers');
            $table->foreign('supplier_id')->references('id')->on('suppliers');
            $table->foreign('created_by')->references('id')->on('users');

            $table->index('date');
            $table->index('checked');
            $table->index('check_whatsapp');

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
