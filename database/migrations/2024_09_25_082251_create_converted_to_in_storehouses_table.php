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
        Schema::create('converted_to_in_storehouses', function (Blueprint $table) {
            $table->id();
            $table->string('convertible_type');
            $table->unsignedBigInteger('convertible_id');
            $table->unsignedBigInteger('in_out_storehouse_id');
            $table->foreign('in_out_storehouse_id')->references('id')->on('in_out_storehouses')->onDelete('cascade');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('converted_to_in_storehouses');
    }
};
