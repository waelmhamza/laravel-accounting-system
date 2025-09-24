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
        Schema::create('storehouse_modification_porducts', function (Blueprint $table) {
            $table->id();
            
            $table->unsignedBigInteger('storehouse_modif_id');

            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 17, 3);
            $table->string('note')->nullable();
            $table->timestamps();
            $table->foreign('storehouse_modif_id')->references('id')->on('storehouse_modifications')->onDelete('cascade');
            $table->foreign('product_id')->references('id')->on('products');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('storehouse_modification_porducts');
    }
};
