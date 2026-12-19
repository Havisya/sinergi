<?php
// app/Http/Controllers/Api/LoginController.php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Support\Facades\DB; // Tambahkan DB Facade

class LoginController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $credentials = $request->only('email', 'password');

        if (!Auth::attempt($credentials)) {
            throw ValidationException::withMessages([
                'email' => ['Kredensial yang Anda berikan tidak cocok.'],
            ]);
        }

        $user = Auth::user();
        $user->tokens()->delete();
        $token = $user->createToken('auth_token')->plainTextToken;

        $user->last_login_at = Carbon::now();
        $user->save();

        // =====================================================================
        // DEBUGGING PALING KASAR: Langsung tembak ke tabel karyawan
        // =====================================================================
        $dataKaryawan = DB::table('karyawan')->where('nopek', $user->nopek)->first();

        return response()->json([
            'status' => 'success',
            'message' => 'Login berhasil.',
            'token' => $token,
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'nopek' => $user->nopek,
                'position' => $dataKaryawan?->position,
                'nopek_dari_user' => $user->nopek,
                'nopek_dari_karyawan' => $dataKaryawan ? $dataKaryawan->nopek : 'TIDAK KETEMU',
                'jabatan' => $dataKaryawan ? $dataKaryawan->position : 'TIDAK KETEMU',
                'fungsi' => $dataKaryawan ? $dataKaryawan->func : 'TIDAK KETEMU',
                'last_login_at' => $user->last_login_at->translatedFormat('d F Y, H:i') . ' WIB',
            ],
        ], 200);
    }

    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
        return response()->json(['status' => 'success', 'message' => 'Logout berhasil.']);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'status' => 'success',
            'data' => [
                ...$user->withoutRelations()->toArray(),
                'position' => $user->karyawan?->position,
            ],
        ]);
    }
}
