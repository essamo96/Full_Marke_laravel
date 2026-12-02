<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>جهاز جديد</title>
</head>
<body style="margin:0;padding:0;background:#f4f1ea;font-family:Tahoma,Arial,sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f1ea;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:480px;background:#ffffff;border-radius:12px;padding:32px 24px;">
                    <tr>
                        <td>
                            <p style="margin:0 0 8px;color:#1e3a5f;font-size:18px;font-weight:bold;">أكاديمية العلامة الكاملة</p>
                            <p style="margin:0 0 16px;color:#475569;font-size:15px;">تم اعتماد جهاز أو متصفح جديد على حسابك.</p>
                            <p style="margin:0 0 8px;color:#64748b;font-size:13px;">الجهاز / المتصفح: <strong dir="ltr">{{ $browser }}</strong></p>
                            <p style="margin:0 0 8px;color:#64748b;font-size:13px;">الوقت: {{ $time }}</p>
                            <p style="margin:0 0 16px;color:#64748b;font-size:13px;">الشبكة التقريبية: <span dir="ltr">{{ $ip }}</span></p>
                            <p style="margin:0;color:#94a3b8;font-size:13px;">إن لم تكن أنت، غيّر كلمة المرور وتواصل مع الإدارة فوراً.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
