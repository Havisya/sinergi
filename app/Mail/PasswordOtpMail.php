<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordOtpMail extends Mailable
{
    public function __construct(public string $code, public int $minutes)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Kode reset password E-Presensi');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.password_otp', text: 'emails.password_otp_text');
    }
}
