<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if(!empty($sessionPingUrl))
        <meta name="telegram-session-ping" content="{{ $sessionPingUrl }}">
    @endif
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
        #bindError { display: none; padding: 32px; text-align: center; }
        #bindError.show { display: block; }
    </style>
</head>
<body oncontextmenu="return false;" ondragstart="return false;" onselectstart="return false;">
    <div class="wrap">
        <header>{{ $resource->title }}</header>
        <div id="bindError"></div>
        <div class="frame" id="frame" hidden>
            @if($kind === 'image')
                <img id="fileTarget" alt="{{ $resource->title }}" draggable="false">
            @else
                <iframe id="fileTarget" title="{{ $resource->title }}"></iframe>
            @endif
        </div>
    </div>
    <script src="{{ asset_ver('assets/js/secure-watermark.js') }}"></script>
    <script src="{{ asset_ver('assets/js/telegram-device.js') }}"></script>
    <script src="{{ asset_ver('assets/js/telegram-session.js') }}"></script>
    <script>
        document.addEventListener('keydown', function (e) {
            if (e.key === 'F12' || e.keyCode === 123) e.preventDefault();
            if (e.ctrlKey && e.shiftKey && ['I', 'J', 'C'].indexOf(e.key.toUpperCase()) !== -1) e.preventDefault();
            if (e.ctrlKey && ['U', 'S'].indexOf(e.key.toUpperCase()) !== -1) e.preventDefault();
        });
        if (window.mountSecureWatermark) {
            mountSecureWatermark(document.querySelector('.wrap'), @json($watermark), @json($student->photo_url), { className: 'video-watermark-overlay' });
        }

        var fileUrl = @json($fileUrl);
        var bindUrl = @json($bindUrl ?? '');

        function reveal() {
            var frame = document.getElementById('frame');
            var target = document.getElementById('fileTarget');
            frame.hidden = false;
            if (target.tagName === 'IMG') target.src = fileUrl;
            else target.src = fileUrl;
        }

        function fail(message) {
            var el = document.getElementById('bindError');
            el.textContent = message || 'هذا الحساب مرتبط بجهاز آخر.';
            el.classList.add('show');
        }

        if (window.bindTelegramDevice && bindUrl) {
            window.bindTelegramDevice(bindUrl).then(reveal).catch(function (err) {
                fail(err && err.message);
            });
        } else {
            reveal();
        }
    </script>
</body>
</html>
