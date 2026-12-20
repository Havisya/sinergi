<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\PasswordOtpMail;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * "Lupa password" di aplikasi: minta kode -> periksa kode -> password baru.
 *
 * Email yang tidak terdaftar diperlakukan sama (baris, batas, dan jawabannya),
 * supaya orang lain tidak bisa menebak siapa yang punya akun.
 */
class PasswordOtpController extends Controller
{
    public const RESEND_SECONDS = 60; // dipakai juga oleh limiter di AppServiceProvider
    private const LIFETIME_MINUTES = 10;
    private const MAX_ATTEMPTS = 5;

    /** Mengirim kode baru. Kode dan token sebelumnya langsung batal. */
    public function send(Request $request): JsonResponse
    {
        $email = $this->validated($request)['email'];
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::table('password_otps')->where('created_at', '<', now()->subDay())->delete();
        DB::table('password_otps')->upsert([
            'email' => $email,
            'code_hash' => Hash::make($code),
            'code_expires_at' => now()->addMinutes(self::LIFETIME_MINUTES),
            'attempts' => 0,
            'reset_token_hash' => null,
            'reset_token_expires_at' => null,
            'created_at' => now(),
        ], ['email']);

        if ($user = User::where('email', $email)->first()) {
            $this->mailAfterResponse($user, $code);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Jika email terdaftar, kode verifikasi akan dikirim.',
            'data' => ['expires_in' => self::LIFETIME_MINUTES * 60, 'resend_in' => self::RESEND_SECONDS],
        ]);
    }

    /** Menukar kode yang benar dengan token untuk mengganti password. */
    public function verify(Request $request): JsonResponse
    {
        $data = $this->validated($request, ['code' => ['required', 'string', 'regex:/^[0-9]{6}$/']]);
        $row = fn () => DB::table('password_otps')->where('email', $data['email']);

        // Percobaan dihitung sebelum kode diperiksa, dalam satu query, supaya
        // permintaan bersamaan tidak bisa melewati batas.
        $counted = $row()->whereNotNull('code_hash')
            ->where('code_expires_at', '>', now())
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->increment('attempts');
        $otp = $row()->first();

        if ($counted && $otp?->code_hash && Hash::check($data['code'], $otp->code_hash)
            && User::where('email', $data['email'])->exists()) {
            $token = Str::random(64);
            $used = $row()->where('code_hash', $otp->code_hash)->update([
                'code_hash' => null,
                'reset_token_hash' => hash('sha256', $token),
                'reset_token_expires_at' => now()->addMinutes(self::LIFETIME_MINUTES),
            ]);

            if ($used) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Kode benar.',
                    'data' => ['reset_token' => $token, 'expires_in' => self::LIFETIME_MINUTES * 60],
                ]);
            }
        }

        if ($otp?->code_hash && $otp->attempts >= self::MAX_ATTEMPTS && now()->lt($otp->code_expires_at)) {
            return $this->error('Terlalu banyak percobaan. Minta kode baru.', 429);
        }

        return $this->error('Kode salah atau sudah kedaluwarsa.', 422);
    }

    /** Menyimpan password baru, lalu mengeluarkan akun dari semua perangkat. */
    public function reset(Request $request): JsonResponse
    {
        $data = $this->validated($request, [
            'reset_token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $changed = DB::transaction(function () use ($data) {
            $user = User::where('email', $data['email'])->first();
            // Menghapus baris = memakai token, jadi hanya bisa berhasil sekali.
            $valid = DB::table('password_otps')
                ->where('email', $data['email'])
                ->where('reset_token_hash', hash('sha256', $data['reset_token']))
                ->where('reset_token_expires_at', '>', now())
                ->delete();
            if (!$user || !$valid) return false;

            $user->password = $data['password']; // di-hash oleh cast di model User
            $user->setRememberToken(null);
            $user->save();
            $user->tokens()->delete();

            return true;
        });

        return $changed
            ? response()->json(['status' => 'success', 'message' => 'Password berhasil diganti. Silakan login.'])
            : $this->error('Verifikasi tidak valid atau sudah kedaluwarsa. Ulangi dari awal.', 422);
    }

    /**
     * Dikirim setelah jawaban terkirim: tidak butuh queue worker, kode asli
     * tidak tersimpan di tabel jobs, dan lama respons tidak membocorkan akun.
     */
    private function mailAfterResponse(User $user, string $code): void
    {
        dispatch(function () use ($user, $code) {
            try {
                // Ke alamat milik akun, bukan alamat yang diketik di permintaan.
                Mail::to($user->email)->send(new PasswordOtpMail($code, self::LIFETIME_MINUTES));
            } catch (\Throwable $e) {
                Log::error("Email kode OTP gagal dikirim untuk user ID {$user->id}: {$e->getMessage()}");
            }
        })->afterResponse();
    }

    private function validated(Request $request, array $rules = []): array
    {
        $data = Validator::make($request->all(), ['email' => ['bail', 'required', 'string', 'max:255', 'email:filter']] + $rules, [
            'email.*' => 'Masukkan alamat email yang valid.',
            'code.*' => 'Masukkan 6 digit kode dari email.',
            'reset_token.*' => 'Verifikasi tidak valid atau sudah kedaluwarsa. Ulangi dari awal.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
            'password.*' => 'Password baru tidak valid.',
        ])->stopOnFirstFailure()->validate();

        return ['email' => Str::lower($data['email'])] + $data;
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $message], $status);
    }
}
