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
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('father_name')->nullable();
            $table->string('mother_name')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('birth_place')->nullable();
            $table->string('address');
            $table->string('registered')->nullable();
            $table->string('national_num')->unique();
            $table->string('card_num')->unique();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('mailing_password')->nullable();
            $table->string('front_identity_image');
            $table->string('back_identity_image');
            $table->boolean('money_transfer')->default(0);
            $table->string('mobile_number', 255);
            $table->boolean('available')->default(0);
            $table->boolean('can_chat')->default(0);
            $table->boolean('can_email')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->json('update_history')->nullable();
            $table->softDeletes();
            $table->rememberToken();
            $table->timestamps();

            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');

            $table->index('money_transfer');
            $table->index('available');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
