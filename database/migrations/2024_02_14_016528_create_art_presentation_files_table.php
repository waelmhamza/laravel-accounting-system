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
        Schema::create('art_presentation_files', function (Blueprint $table) {
            $table->id();
            $table->string('file');
            $table->enum('type', [1, 2, 3]);
            $table->unsignedBigInteger('art_presentation_id')->nullable();
            $table->timestamps();

            $table->foreign('art_presentation_id')->references('id')->on('art_presentations')->onDelete('cascade');

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('art_presentation_files');
    }
};
