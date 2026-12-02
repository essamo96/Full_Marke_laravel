<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>رمز التحقق</title>
</head>
<body style="margin:0;padding:0;background:#f4f1ea;font-family:Tahoma,Arial,sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f1ea;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:480px;background:#ffffff;border-radius:12px;padding:32px 24px;text-align:center;">
                    <tr>
                        <td>
                            <p style="margin:0 0 8px;color:#1e3a5f;font-size:18px;font-weight:bold;">أكاديمية العلامة الكاملة</p>
                            <p style="margin:0 0 24px;color:#475569;font-size:15px;">رمز التحقق من بريدك الإلكتروني</p>
                            <p style="margin:0 0 8px;color:#64748b;font-size:13px;">انسخ هذا الرمز والصقه في صفحة التحقق:</p>
                            <p style="margin:0 0 24px;font-size:32px;font-weight:bold;letter-spacing:10px;color:#1e3a5f;background:#eef4ff;padding:16px 20px;border-radius:8px;display:inline-block;direction:ltr;-webkit-user-select:all;user-select:all;font-family:Consolas,'Courier New',monospace;">{{ $code }}</p>
                            <p style="margin:0;color:#94a3b8;font-size:13px;">صالح لمدة {{ $minutesLabel }}. لا تشارك هذا الرمز مع أحد.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
