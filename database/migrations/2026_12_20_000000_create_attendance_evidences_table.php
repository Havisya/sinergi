<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Foto dan lokasi untuk setiap absen masuk dan pulang dari aplikasi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_evidences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('absensi_id')->constrained('absensi')->cascadeOnDelete();
            $table->enum('type', ['in', 'out']);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy', 8, 2)->comment('Meter, dari perangkat');
            $table->string('photo_path');
            // Waktu perangkat, hanya data pendukung. Jam resmi ada di tabel absensi.
            $table->dateTime('location_recorded_at');
            $table->dateTime('photo_taken_at');
            $table->timestamps();

            $table->unique(['absensi_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_evidences');
    }
};
