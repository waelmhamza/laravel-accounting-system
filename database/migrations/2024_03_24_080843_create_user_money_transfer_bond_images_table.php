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
        Schema::create('user_money_transfer_bond_images', function (Blueprint $table) {
            $table->id();
            $table->text('image');
            $table->unsignedBigInteger('user_money_transfer_bond_id');
            $table->timestamps();

            $table->foreign('user_money_transfer_bond_id', 'umtb_fk')->references('id')->on('user_money_transfer_bonds')->onDelete('cascade');
            
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_money_transfer_bond_images');
    }
};
