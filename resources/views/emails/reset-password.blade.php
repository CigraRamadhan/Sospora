<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Kata Sandi Akun SOSPORA</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:'Inter',Arial,Helvetica,sans-serif;color:#1e293b;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f1f5f9;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 4px 12px rgba(15,23,42,0.06);">
                    <tr>
                        <td style="background:linear-gradient(135deg,#1e3a8a,#1d4ed8);padding:28px 32px;text-align:center;">
                            <h1 style="margin:0;color:#ffffff;font-size:22px;font-weight:800;letter-spacing:0.5px;">SOSPORA</h1>
                            <p style="margin:6px 0 0;color:#dbeafe;font-size:12px;">Sistem Informasi Sarana Olahraga • Dispora Kota Bandung</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:32px;">
                            <h2 style="margin:0 0 12px;font-size:18px;font-weight:700;color:#0f172a;">
                                Halo, {{ $user->nama ?? $user->name ?? 'Pengguna' }}!
                            </h2>
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#475569;">
                                Kami menerima permintaan untuk mereset kata sandi akun SOSPORA Anda. Klik tombol di bawah ini untuk membuat kata sandi baru:
                            </p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:24px 0;">
                                <tr>
                                    <td align="center">
                                        <a href="{{ $url }}" style="display:inline-block;padding:13px 28px;background-color:#2563eb;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;border-radius:10px;">
                                            Reset Kata Sandi
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0 0 12px;font-size:13px;line-height:1.6;color:#64748b;">
                                Tautan reset kata sandi ini hanya berlaku selama <strong>{{ $expireMinutes }} menit</strong>. Jika Anda tidak merasa melakukan permintaan ini, abaikan email ini dan kata sandi Anda tidak akan berubah.
                            </p>

                            <hr style="border:none;border-top:1px solid #e2e8f0;margin:24px 0;">

                            <p style="margin:0 0 8px;font-size:12px;color:#64748b;">
                                Jika tombol di atas tidak berfungsi, salin dan tempel tautan berikut ke browser Anda:
                            </p>
                            <p style="margin:0;font-size:12px;word-break:break-all;color:#2563eb;">
                                <a href="{{ $url }}" style="color:#2563eb;">{{ $url }}</a>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color:#f8fafc;padding:20px 32px;text-align:center;border-top:1px solid #e2e8f0;">
                            <p style="margin:0;font-size:12px;color:#94a3b8;">
                                &copy; {{ date('Y') }} SOSPORA — Dinas Pemuda dan Olahraga Kota Bandung
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
