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
        if (Schema::hasTable('karyawan')) return;

        Schema::create('karyawan', function (Blueprint $table) {
            $table->id();
            $table->string('nopek')->unique();
            $table->string('name');
            $table->string('position');
            $table->enum('category', ['PWTT', 'PWT', 'TAD', 'Security'])->nullable();
            $table->string('func')->nullable();
            $table->enum('work_system', ['Shift', 'Non-Shift'])->nullable();
            $table->string('schedule', 100)->nullable();
            $table->enum('status', ['Aktif', 'Cuti', 'Non-Aktif', 'Dinas'])->default('Aktif');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Sengaja kosong: rollback tidak boleh menghapus data yang sudah ada
        // sebelum migration ini dibuat ulang. Untuk mengulang dari nol pakai
        // migrate:fresh.
    }
};
