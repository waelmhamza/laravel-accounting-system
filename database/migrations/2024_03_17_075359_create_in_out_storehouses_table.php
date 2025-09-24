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
        Schema::create('in_out_storehouses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('code');
            $table->date('date');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->enum('type',[1,2]);
            $table->boolean('checked')->default(0);
            $table->string('note', 1000)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->json('update_history')->nullable();
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');
            $table->foreign('supplier_id')->references('id')->on('suppliers');
            $table->foreign('customer_id')->references('id')->on('customers');
            $table->softDeletes();
            $table->timestamps();

            $table->index('date');
            $table->index('type');
            $table->index('checked');

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('in_out_storehouses');
    }
};
