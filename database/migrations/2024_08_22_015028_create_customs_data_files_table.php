<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('customs_data_files', function (Blueprint $table) {
            $table->id();
            $table->string('file');
            $table->enum('type', [1, 2, 3]);
            $table->unsignedBigInteger('customs_data_id');
            $table->timestamps();

            $table->foreign('customs_data_id')->references('id')->on('customs_data')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customs_datas_files');
    }
};
