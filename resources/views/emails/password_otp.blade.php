<!DOCTYPE html>
<html lang="id">
<body style="margin:0;padding:24px;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <div style="max-width:480px;margin:0 auto;padding:24px;background:#ffffff;border-radius:12px;">
        <h1 style="margin:0 0 16px;font-size:20px;">Reset password E-Presensi</h1>
        <p style="margin:0 0 16px;font-size:16px;line-height:1.5;">Masukkan kode ini di aplikasi untuk membuat password baru:</p>
        <p style="margin:0 0 16px;padding:16px;background:#f4f6f8;border-radius:8px;text-align:center;font-size:32px;font-weight:bold;letter-spacing:8px;">{{ $code }}</p>
        <p style="margin:0 0 16px;font-size:16px;line-height:1.5;">Kode berlaku {{ $minutes }} menit. Jangan berikan kode ini kepada siapa pun, termasuk admin.</p>
        <p style="margin:0;font-size:14px;line-height:1.5;color:#4b5563;">Tidak meminta kode ini? Abaikan email ini. Password Anda tidak berubah.</p>
    </div>
</body>
</html>
