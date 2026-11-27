<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Email Baru BizPonsel</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f4f7fb; margin: 0; padding: 0;">
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f4f7fb; padding: 40px 10px;">
        <tr>
            <td align="center">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px; background-color: #ffffff; border-radius: 16px; overflow: hidden; border: 1px solid #dde6f0;">
                    <tr>
                        <td style="background: linear-gradient(135deg, #072B50 0%, #0c3e75 100%); padding: 34px 40px; text-align: center;">
                            <div style="font-size: 24px; font-weight: 800; color: #ffffff;">
                                <span style="color: #FE0808;">BIZ</span> PONSEL
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 38px 40px;">
                            <h1 style="margin: 0 0 12px; font-size: 22px; color: #072B50;">Halo, {{ $nama }}!</h1>
                            <p style="margin: 0 0 16px; font-size: 15px; line-height: 1.8; color: #4b5563;">
                                Kami menerima permintaan untuk menggunakan alamat email berikut pada akun
                                BizPonsel Anda:
                            </p>
                            <p style="margin: 0 0 20px; font-size: 15px; font-weight: 700; color: #072B50; word-break: break-all;">
                                {{ $emailBaru }}
                            </p>
                            <p style="margin: 0 0 20px; font-size: 15px; line-height: 1.8; color: #4b5563;">
                                Klik tombol di bawah untuk memverifikasi. Email akun Anda belum berubah
                                sebelum tautan ini dikonfirmasi.
                            </p>
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin: 26px 0;">
                                <tr>
                                    <td align="center" style="border-radius: 10px; background-color: #072B50;">
                                        <a href="{{ $url }}" target="_blank"
                                           style="display: inline-block; padding: 14px 30px; font-size: 15px; font-weight: 700; color: #ffffff; text-decoration: none; border-radius: 10px;">
                                            Verifikasi Email Baru
                                        </a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin: 0; font-size: 14px; line-height: 1.7; color: #6b7280;">
                                Tautan berlaku terbatas dan hanya dapat dipakai sekali. Bila Anda tidak
                                meminta perubahan email, abaikan email ini — email akun Anda tetap aman.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 20px 40px 30px; border-top: 1px solid #eef2f7;">
                            <p style="margin: 0; font-size: 12px; line-height: 1.7; color: #9ca3af;">
                                Email ini dikirim otomatis oleh BizPonsel. Jangan balas email ini.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
