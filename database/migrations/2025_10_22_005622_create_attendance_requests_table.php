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
        if (Schema::hasTable('attendance_requests')) return;

        Schema::create('attendance_requests', function (Blueprint $table) {
            $table->id();
            $table->string('nopek');
            $table->foreign('nopek')->references('nopek')->on('karyawan')->cascadeOnDelete();
            $table->string('employee_name');
            $table->date('date_from');
            $table->date('date_to');
            $table->string('type');
            $table->string('reason');
            $table->text('details')->nullable();
            $table->enum('status', ['Pending', 'Approved', 'Rejected'])->default('Pending');
            $table->text('reviewer_notes')->nullable();
            $table->unsignedBigInteger('reviewer_id')->nullable();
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
