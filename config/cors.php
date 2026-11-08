<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    */

   'paths' => ['api/*', 'login', 'logout', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    /*
    |--------------------------------------------------------------------------
    | Allowed Origins (Asal yang Diizinkan)
    |--------------------------------------------------------------------------
    | Kami mengizinkan semua port localhost yang mungkin digunakan oleh React/Vite.
    */

    'allowed_origins' => [
    // Production
    'https://sinergi.ftseisiak.com',

    // Development
    'http://localhost:5173',
    'http://127.0.0.1:5173',
    'http://localhost:5174',
    'http://127.0.0.1:5174',
    'http://localhost:5175',
    'http://127.0.0.1:5175',
    'http://localhost:5176',
    'http://127.0.0.1:5176',
    'http://localhost:3000',
    'http://127.0.0.1:3000',
    
    ],
    // Hapus duplikasi 'http://127.0.0.1:5174' yang kedua.
    // Pastikan tidak ada karakter tersembunyi (seperti spasi di akhir baris yang dicantumkan sebagai komentar).

    'allowed_origins_patterns' => [],

    /*
    |--------------------------------------------------------------------------
    | Allowed Headers (Header yang Diizinkan)
    |--------------------------------------------------------------------------
    */
    'allowed_headers' => ['Content-Type', 'Authorization', 'X-Requested-With'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
