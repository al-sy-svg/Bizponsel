<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $judul }}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f4f7fb; margin: 0; padding: 0; -webkit-font-smoothing: antialiased;">
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f4f7fb; padding: 40px 10px;">
        <tr>
            <td align="center">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px; background-color: #ffffff; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 18px rgba(7, 43, 80, 0.05); border: 1px solid #dde6f0;">
                    <tr>
                        <td style="background: linear-gradient(135deg, #072B50 0%, #0c3e75 100%); padding: 34px 40px; text-align: center;">
                            <div style="font-size: 24px; font-weight: 800; color: #ffffff; letter-spacing: -0.3px;">
                                <span style="color: #FE0808;">BIZ</span> PONSEL
                            </div>
                            <div style="font-size: 11px; color: rgba(255,255,255,.6); letter-spacing: 3px; margin-top: 6px;">KEAMANAN AKUN</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 38px 40px 12px;">
                            <h1 style="margin: 0 0 10px; font-size: 22px; line-height: 1.3; color: #072B50;">Halo, {{ $nama }}!</h1>
                            <p style="margin: 0 0 18px; font-size: 15px; line-height: 1.8; color: #4b5563;">
                                {{ $judul }}
                            </p>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 18px 0; background: #f8fafc; border: 1px solid #e5ebf3; border-radius: 12px;">
                                <tr>
                                    <td style="padding: 16px 18px;">
                                        @foreach ($baris as $barisTeks)
                                            <p style="margin: 0 0 8px; font-size: 14px; line-height: 1.7; color: #334155;">{{ $barisTeks }}</p>
                                        @endforeach
                                    </td>
                                </tr>
                            </table>

                            @if ($url)
                                <table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin: 26px 0;">
                                    <tr>
                                        <td align="center" style="border-radius: 10px; background-color: #072B50;">
                                            <a href="{{ $url }}" target="_blank"
                                               style="display: inline-block; padding: 14px 30px; font-size: 15px; font-weight: 700; color: #ffffff; text-decoration: none; border-radius: 10px;">
                                                {{ $labelUrl ?: 'Buka BizPonsel' }}
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            <p style="margin: 0 0 8px; font-size: 14px; line-height: 1.7; color: #6b7280;">
                                Bila Anda tidak merasa melakukan aktivitas ini, segera ganti password akun
                                dan keluarkan semua perangkat lain dari halaman Keamanan.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 20px 40px 34px; border-top: 1px solid #eef2f7;">
                            <p style="margin: 0; font-size: 12px; line-height: 1.6; color: #94a3b8;">
                                Email otomatis dari BizPonsel. Jangan membalas email ini.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
