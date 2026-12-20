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
        if (Schema::hasTable('absensi')) return;

        Schema::create('absensi', function (Blueprint $table) {
            $table->id();
            $table->string('nip')->index();
            $table->dateTime('clock_in_time');
            $table->string('status')->default('Hadir');
            $table->string('device_id')->nullable();
            $table->timestamps();
            $table->timestamp('clock_out_time')->nullable();
            $table->string('alasan_koreksi', 500)->nullable();
            $table->enum('status_koreksi', ['Diajukan', 'Disetujui', 'Ditolak'])->nullable();
        });
    }

    public function down(): void
    {
        // Sengaja kosong: rollback tidak boleh menghapus data yang sudah ada
        // sebelum migration ini dibuat ulang. Untuk mengulang dari nol pakai
        // migrate:fresh.
    }
};
