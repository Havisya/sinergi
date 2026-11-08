
<?php

use Illuminate\Support\Facades\Route;

// Halaman utama backend diarahkan ke frontend production
Route::get('/', function () {
    return redirect(env('FRONTEND_URL', 'https://sinergi.ftseisiak.com'));
});

// Reset password diarahkan ke frontend production
Route::get('/reset-password/{token}', function ($token) {
    $frontendBaseUrl = env('FRONTEND_URL', 'https://sinergi.ftseisiak.com');

    return redirect(
        "{$frontendBaseUrl}/reset-password?token={$token}"
    );
})->name('password.reset');

// Fallback diarahkan ke frontend production
Route::fallback(function () {
    return redirect(env('FRONTEND_URL', 'https://sinergi.ftseisiak.com'));
});
