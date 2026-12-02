<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>غير مصرّح</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; font-family: Tahoma, Arial, sans-serif; background: #f5f7fb; color: #1f2937; }
        .box { max-width: 460px; margin: 24px; padding: 32px; background: #fff; border-radius: 14px; box-shadow: 0 6px 24px rgba(15, 23, 42, .08); text-align: center; }
        h1 { font-size: 20px; margin: 0 0 12px; }
        p { margin: 0 0 12px; line-height: 1.8; color: #4b5563; }
        .code { display: inline-block; margin-top: 4px; padding: 4px 10px; border-radius: 8px; background: #eef2ff; color: #3730a3; font-family: Consolas, monospace; font-size: 13px; }
        a { display: inline-block; margin-top: 16px; padding: 10px 22px; border-radius: 8px; background: #2563eb; color: #fff; text-decoration: none; }
    </style>
</head>
<body>
    <div class="box">
        <h1>غير مصرّح لك بمشاهدة هذا المحتوى</h1>
        <p>{{ $message }}</p>
        <span class="code">{{ $code }}</span>
        <div>
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('student.dashboard') }}">رجوع</a>
        </div>
    </div>
</body>
</html>
