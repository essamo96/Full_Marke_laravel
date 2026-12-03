<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <title>{{ $resource->title }}</title>
    <style>
        html, body { margin: 0; padding: 0; min-height: 100%; background: #0b0b0e; color: #f5f5f5; font-family: Tajawal, system-ui, sans-serif; }
        .wrap { position: relative; min-height: 100dvh; display: flex; flex-direction: column; }
        header { padding: 12px 16px; font-weight: 700; }
        .frame { flex: 1; display: flex; align-items: center; justify-content: center; padding: 12px; }
        img { max-width: 100%; max-height: calc(100dvh - 64px); object-fit: contain; }
        iframe, embed, object { width: 100%; height: calc(100dvh - 64px); border: 0; background: #111; }
        .note { padding: 24px; text-align: center; line-height: 1.7; }
    </style>
</head>
<body oncontextmenu="return false;" ondragstart="return false;" onselectstart="return false;">
    <div class="wrap">
        <header>{{ $resource->title }}</header>
        <div class="frame" id="frame">
            @if($kind === 'image')
                <img src="{{ $fileUrl }}" alt="{{ $resource->title }}" draggable="false">
            @elseif($kind === 'pdf')
                <iframe src="{{ $fileUrl }}" title="{{ $resource->title }}"></iframe>
            @else
                <p class="note">هذا المرفق يُعرض داخل المنصة فقط. لا يوجد رابط تحميل مباشر.</p>
            @endif
        </div>
    </div>
    <script src="{{ asset_ver('assets/js/secure-watermark.js') }}"></script>
    <script>
        document.addEventListener('keydown', function (e) {
            if (e.key === 'F12' || e.keyCode === 123) e.preventDefault();
            if (e.ctrlKey && e.shiftKey && ['I', 'J', 'C'].indexOf(e.key.toUpperCase()) !== -1) e.preventDefault();
            if (e.ctrlKey && ['U', 'S'].indexOf(e.key.toUpperCase()) !== -1) e.preventDefault();
        });
        if (window.mountSecureWatermark) {
            mountSecureWatermark(document.querySelector('.wrap'), @json($watermark), @json($student->photo_url), { className: 'video-watermark-overlay' });
        }
    </script>
</body>
</html>
