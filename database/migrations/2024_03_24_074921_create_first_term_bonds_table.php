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
        Schema::create('first_term_bonds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('code');
            $table->decimal('box_balances', 17, 3);
            $table->decimal('customer_balances', 17, 3);
            $table->decimal('first_term_invoices_balances', 17, 3);
            $table->decimal('capital', 17, 3);
            $table->decimal('supplier_balances', 17, 3);
            $table->decimal('partners_expenses', 17, 3)->nullable();
            $table->decimal('stock_exchange')->nullable();
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('currency_id');
            $table->unsignedBigInteger('created_by');
            $table->json('update_history')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('category_id')->references('id')->on('categories')->onDelete('restrict');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');
            
            $table->index('capital');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('first_term_bonds');
    }
};
