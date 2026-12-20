<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration asli tabel ini hilang dari repository, jadi dibuat ulang dari
 * struktur database yang berjalan. Nama file harus tetap sama: di server nama
 * ini sudah tercatat selesai, sehingga dilewati.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Database lama yang belum mencatat migration ini sudah punya tabelnya.
        if (Schema::hasTable('kunjungan_dinas')) return;

        Schema::create('kunjungan_dinas', function (Blueprint $table) {
            $table->id();
            $table->string('nopek');
            $table->string('name');
            $table->string('position')->nullable();
            $table->timestamps();
            $table->string('department')->nullable();
            $table->date('date')->nullable();
            $table->string('destination')->nullable();
            $table->text('purpose')->nullable();
            $table->enum('status', ['present', 'late', 'absent'])->nullable()->default('present');
        });
    }

    public function down(): void
    {
        // Sengaja kosong: rollback tidak boleh menghapus data yang sudah ada
        // sebelum migration ini dibuat ulang. Untuk mengulang dari nol pakai
        // migrate:fresh.
    }
};
