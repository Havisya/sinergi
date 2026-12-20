<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kode OTP "Lupa password" di aplikasi: satu baris per email.
 * Terpisah dari password_reset_tokens yang dipakai alur link di web.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('password_otps', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('code_hash')->nullable(); // null = sudah dipakai
            $table->dateTime('code_expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('reset_token_hash', 64)->nullable();
            $table->dateTime('reset_token_expires_at')->nullable();
            $table->dateTime('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_otps');
    }
};
