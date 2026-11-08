<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Atribut yang bisa diisi (mass assignable)
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',             // Role user (Admin, Manajer, Pengawas Fungsi, Pekerja)
        'nopek',            // Foreign key ke tabel karyawan
        'last_login_at',    // Waktu login terakhir
    ];

    /**
     * Atribut yang disembunyikan saat serialisasi (misal ke JSON)
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Atribut yang otomatis di-cast ke tipe data tertentu
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',           // Laravel otomatis hash password
        'last_login_at' => 'datetime',    // Carbon instance
    ];

    /**
     * Relasi ke tabel Karyawan
     * Satu user terhubung ke satu data karyawan (berdasarkan nopek)
     */
    public function karyawan()
    {
        return $this->belongsTo(Karyawan::class, 'nopek', 'nopek');
    }

    /**
     * Helper untuk cek apakah user adalah Admin atau Super Admin
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, ['Super Admin', 'Admin']);
    }

    /**
     * Helper untuk cek apakah user adalah Manajer
     */
    public function isManajer(): bool
    {
        return $this->role === 'Manajer';
    }

    /**
     * Helper untuk cek apakah user adalah Pengawas Fungsi
     */
    public function isPengawasFungsi(): bool
    {
        return $this->role === 'Pengawas Fungsi';
    }

    /**
     * Helper untuk cek apakah user adalah Pekerja
     */
    public function isPekerja(): bool
    {
        return $this->role === 'Pekerja';
    }
}
