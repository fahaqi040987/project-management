<?php

namespace App\Notifications;

use Filament\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

class VerifyEmail extends BaseVerifyEmail
{
    /**
     * Bangun email verifikasi berbahasa Indonesia dengan template brand aplikasi.
     */
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verifikasi Alamat Email Anda — '.config('app.name'))
            ->view('emails.verify-email', [
                'user' => $notifiable,
                'verificationUrl' => $this->url,
                'expiresInMinutes' => (int) config('auth.verification.expire', 60),
                'appName' => config('app.name'),
            ]);
    }
}
