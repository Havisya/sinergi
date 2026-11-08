<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class AuthController extends Controller
{
    /**
     * Proses Login User
     */
    public function login(Request $request)
    {
        // 1. Validasi input
        $request->validate([
            'email' => 'required|email',
            'password' => 'required'
        ]);

        // 2. Cari user berdasarkan email
        $user = User::where('email', $request->email)->first();

        // 3. Cek apakah user ada dan password cocok
        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Email atau password salah.'
            ], 401);
        }

        // 4. Cek apakah akun aktif (opsional, jika Anda punya kolom status di user)
        // if ($user->status !== 'Aktif') { ... }

        // 5. Update waktu login terakhir
        $user->update(['last_login_at' => Carbon::now()]);

        // 6. Hapus token lama (opsional, agar 1 user hanya punya 1 sesi aktif)
        // $user->tokens()->delete();

        // 7. Buat token baru dengan Sanctum
        $token = $user->createToken('auth_token')->plainTextToken;

        // 8. Return response JSON
        return response()->json([
            'status' => 'success',
            'message' => 'Login berhasil',
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'nopek' => $user->nopek,
                // Ambil jabatan dari tabel karyawan (jika ada relasinya)
                'jabatan' => $user->karyawan ? $user->karyawan->position : null,
                'fungsi' => $user->karyawan ? $user->karyawan->func : null,
            ]
        ], 200);
    }

    /**
     * Proses Logout User
     */
    public function logout(Request $request)
    {
        // Hapus token yang sedang digunakan untuk request ini
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Logout berhasil. Token telah dihapus.'
        ], 200);
    }

    /**
     * Mendapatkan data user yang sedang login (Profile)
     */
    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'nopek' => $user->nopek,
                'jabatan' => $user->karyawan ? $user->karyawan->position : null,
            ]
        ], 200);
    }
}
