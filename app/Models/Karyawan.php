<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Karyawan extends Model
{
    use HasFactory;

    /**
     * Nama tabel yang terhubung dengan model ini.
     *
     * @var string
     */
    protected $table = 'karyawan';

    /**
     * Primary key tabel (default: id).
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * Menandakan apakah primary key auto-increment.
     *
     * @var bool
     */
    public $incrementing = true;

    /**
     * Kolom yang bisa diisi (mass assignment).
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nopek',
        'name',
        'position',
        'status',
        // Kolom Baru
        'category',
        'func',
        'work_system',
        'schedule',
    ];

    /**
     * Relasi balik ke tabel User.
     * Satu Karyawan hanya terhubung ke satu User (berdasarkan nopek).
     */
    public function user()
    {
        return $this->hasOne(User::class, 'nopek', 'nopek');
    }

    /**
     * Relasi ke tabel Absensi.
     * Satu Karyawan bisa memiliki banyak data Absensi.
     * (Bisa Anda aktifkan nanti jika sudah masuk ke Iterasi Presensi).
     */
    // public function absensi()
    // {
    //     return $this->hasMany(Absensi::class, 'nip', 'nopek');
    // }
}
