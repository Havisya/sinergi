<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Titik dan radius lokasi kerja, serta hasil pemeriksaannya di tiap absen. */
return new class extends Migration
{
    private const OFFICE = 'PT PERTAMINA PATRA NIAGA FUEL TERMINAL SEI SIAK';

    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            // Lokasi tanpa koordinat tidak ikut membatasi absen.
            $table->decimal('latitude', 10, 7)->nullable()->after('address');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->unsignedInteger('radius_meters')->default(200)->after('longitude');
        });

        Schema::table('attendance_evidences', function (Blueprint $table) {
            $table->unsignedInteger('distance_meters')->nullable()->after('accuracy')
                ->comment('Jarak ke lokasi kerja terdekat');
            $table->boolean('outside_work_area')->default(false)->after('distance_meters');
        });

        // Kantor: HF26+CJ2, Jl. Tanjung Datuk, Tj. Rhu, Lima Puluh, Pekanbaru.
        $area = ['latitude' => 0.5510130, 'longitude' => 101.4615160, 'radius_meters' => 200, 'updated_at' => now()];
        if (!DB::table('locations')->where('name', self::OFFICE)->update($area)) {
            DB::table('locations')->insert($area + [
                'name' => self::OFFICE, 'address' => 'JL.TANJUNG DATUK', 'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('attendance_evidences', fn (Blueprint $table) => $table->dropColumn(['distance_meters', 'outside_work_area']));
        Schema::table('locations', fn (Blueprint $table) => $table->dropColumn(['latitude', 'longitude', 'radius_meters']));
    }
};
