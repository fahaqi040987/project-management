<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="x-apple-disable-message-reformatting">
    <title>Verifikasi Alamat Email</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background-color: #f3f4f6;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #374151;
            -webkit-font-smoothing: antialiased;
        }

        table {
            border-collapse: collapse;
        }

        a {
            text-decoration: none;
        }

        .wrapper {
            width: 100%;
            background-color: #f3f4f6;
            padding: 32px 12px;
        }

        .container {
            width: 100%;
            max-width: 600px;
            margin: 0 auto;
            background-color: #ffffff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.08);
        }

        .header {
            background-color: #667eea;
            background-image: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 40px 30px;
            text-align: center;
        }

        .header-icon {
            display: inline-block;
            width: 60px;
            height: 60px;
            line-height: 60px;
            border-radius: 50%;
            background-color: rgba(255, 255, 255, 0.2);
            color: #ffffff;
            font-size: 28px;
            margin-bottom: 16px;
        }

        .header h1 {
            margin: 0 0 8px;
            color: #ffffff;
            font-size: 24px;
            font-weight: 700;
            line-height: 1.3;
        }

        .header p {
            margin: 0;
            color: rgba(255, 255, 255, 0.9);
            font-size: 15px;
        }

        .content {
            padding: 36px 30px 28px;
        }

        .greeting {
            margin: 0 0 14px;
            font-size: 18px;
            font-weight: 600;
            color: #111827;
        }

        .text {
            margin: 0 0 16px;
            font-size: 15px;
            line-height: 1.7;
            color: #4b5563;
        }

        .button-wrapper {
            text-align: center;
            margin: 30px 0;
        }

        .button {
            display: inline-block;
            padding: 14px 34px;
            border-radius: 10px;
            background-color: #667eea;
            background-image: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #ffffff !important;
            font-size: 16px;
            font-weight: 600;
            letter-spacing: 0.2px;
        }

        .fallback {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 16px 18px;
            margin: 0 0 20px;
        }

        .fallback-label {
            margin: 0 0 8px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #6b7280;
        }

        .fallback-url {
            margin: 0;
            font-size: 12px;
            line-height: 1.6;
            color: #4f46e5;
            word-break: break-all;
        }

        .note {
            margin: 0;
            font-size: 13px;
            line-height: 1.7;
            color: #6b7280;
        }

        .footer {
            background-color: #f9fafb;
            border-top: 1px solid #e5e7eb;
            padding: 22px 30px;
            text-align: center;
        }

        .footer p {
            margin: 0;
            font-size: 12px;
            line-height: 1.6;
            color: #9ca3af;
        }

        @media only screen and (max-width: 600px) {
            .content {
                padding: 28px 20px 22px !important;
            }

            .header {
                padding: 32px 20px !important;
            }
        }
    </style>
</head>

<body>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="wrapper">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="container">
                    <tr>
                        <td class="header">
                            <div class="header-icon">&#9993;</div>
                            <h1>Verifikasi Alamat Email</h1>
                            <p>Satu langkah lagi untuk mengaktifkan akun {{ $appName }} Anda</p>
                        </td>
                    </tr>
                    <tr>
                        <td class="content">
                            <p class="greeting">Halo, {{ $user->name }}!</p>

                            <p class="text">
                                Terima kasih telah mendaftar di <strong>{{ $appName }}</strong>. Untuk memastikan
                                alamat email ini benar milik Anda, silakan klik tombol di bawah ini untuk
                                memverifikasi akun.
                            </p>

                            <div class="button-wrapper">
                                <a href="{{ $verificationUrl }}" class="button" target="_blank" rel="noopener">
                                    Verifikasi Email Saya
                                </a>
                            </div>

                            <div class="fallback">
                                <p class="fallback-label">Tombol tidak berfungsi? Salin tautan berikut</p>
                                <p class="fallback-url">{{ $verificationUrl }}</p>
                            </div>

                            <p class="note">
                                Tautan verifikasi ini berlaku selama <strong>{{ $expiresInMinutes }} menit</strong>
                                dan hanya bisa dipakai satu kali. Jika sudah kedaluwarsa, buka halaman verifikasi
                                di aplikasi untuk mengirim ulang email.
                            </p>

                            <p class="note" style="margin-top: 16px;">
                                Jika Anda tidak merasa mendaftar di {{ $appName }}, abaikan email ini — akun tidak
                                akan aktif tanpa verifikasi.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td class="footer">
                            <p>&copy; {{ now()->year }} {{ $appName }}. Email ini dikirim otomatis, mohon tidak membalas.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
