<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $roles = [
            'Super Admin' => 'super admin',
            'Admin' => 'admin',
            'Pekerja' => 'pekerja',
            'Pengawas Fungsi' => 'pengawas',
            'Pengawas' => 'pengawas',
            'Manajer' => 'manager',
            'Manager' => 'manager',
            'HR Admin' => 'hr admin',
            'Lokasi Admin' => 'lokasi admin',
        ];

        foreach ($roles as $legacyRole => $normalizedRole) {
            DB::table('users')
                ->where('role', $legacyRole)
                ->update(['role' => $normalizedRole]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $roles = [
            'super admin' => 'Super Admin',
            'admin' => 'Admin',
            'pekerja' => 'Pekerja',
            'pengawas' => 'Pengawas Fungsi',
            'manager' => 'Manajer',
            'hr admin' => 'HR Admin',
            'lokasi admin' => 'Lokasi Admin',
        ];

        foreach ($roles as $normalizedRole => $legacyRole) {
            DB::table('users')
                ->where('role', $normalizedRole)
                ->update(['role' => $legacyRole]);
        }
    }
};
