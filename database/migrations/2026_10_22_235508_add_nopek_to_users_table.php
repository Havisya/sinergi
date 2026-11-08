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
        Schema::table('users', function (Blueprint $table) {
            // Tambahkan kolom nopek setelah id
            $table->string('nopek')->nullable()->after('id');

            // Buat relasi foreign key ke tabel karyawan
            $table->foreign('nopek')->references('nopek')->on('karyawan')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Hapus foreign key dan kolom jika di-rollback
            $table->dropForeign(['nopek']);
            $table->dropColumn('nopek');
        });
    }
};
