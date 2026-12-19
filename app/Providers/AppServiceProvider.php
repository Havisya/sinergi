<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Batas login. Batas per IP dibuat longgar karena satu kantor bisa
        // memakai alamat IP yang sama.
        RateLimiter::for('login', function (Request $request) {
            $tooMany = fn (Request $request, array $headers) => Response::json([
                'status' => 'error',
                'message' => 'Terlalu banyak percobaan login. Coba lagi dalam 1 menit.',
            ], 429, $headers);
            $email = $request->input('email');
            $email = is_string($email) ? Str::lower(trim($email)) : '';

            return [
                Limit::perMinute(60)->by('ip:' . $request->ip())->response($tooMany),
                Limit::perMinute(5)->by('akun:' . $email . '|' . $request->ip())->response($tooMany),
            ];
        });

        // // FIX UTAMA: Memaksa API merespons dengan JSON 401 Unauthorized
        // // ketika otentikasi gagal, mencegah respons HTML/redirect.

        // // Menggunakan mekanisme extend Guard Sanctum untuk memastikan respons JSON
        // Auth::extend('sanctum', function ($app, $name, array $config) {
        //     return tap(Auth::guard('sanctum'), function ($guard) {
        //         // Terapkan respons JSON untuk semua request ke /api/*
        //         $guard->shouldRespond(function (Request $request) {
        //             // Cek apakah request berasal dari endpoint API
        //             if ($request->is('api/*')) {
        //                 // Jika unauthenticated, kembalikan respons JSON 401
        //                 return Response::json(['message' => 'Unauthenticated.'], 401);
        //             }
        //         });
        //     });
        // });

        // Catatan: Jika ini tidak berhasil, masalah ada di file 'app/Exceptions/Handler.php'
    }
}
