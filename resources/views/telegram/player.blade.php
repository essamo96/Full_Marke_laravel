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
        html, body {
            margin: 0;
            padding: 0;
            width: 100%;
            height: 100%;
            min-height: 100dvh;
            background: #0b0b0e;
            color: #fff;
            font-family: Tajawal, system-ui, sans-serif;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        #playerShell {
            position: relative;
            width: min(100%, 960px, calc(100dvh * 16 / 9));
            aspect-ratio: 16 / 9;
            background: #000;
        }
        #playerRoot, #playerError { position: absolute; inset: 0; }
        #playerError { display: none; align-items: center; justify-content: center; padding: 24px; text-align: center; }
        #playerError.show { display: flex; }
    </style>
</head>
<body oncontextmenu="return false;" ondragstart="return false;" onselectstart="return false;">
    <div id="playerShell">
        <div id="playerRoot"></div>
        <div id="playerError"></div>
    </div>
    @if(($context ?? 'mini') === 'browser')
        <p style="display:none" id="playerHardeningNote">المشاهدة عبر رابط موقّت مع علامة مائية. التحميل والنسخ يُقيَّدان من المنصة؛ تصوير الشاشة وأدوات النظام خارج السيطرة.</p>
    @endif
    <script src="{{ asset_ver('assets/js/secure-watermark.js') }}"></script>
    <script src="{{ asset_ver('assets/vendor/hls/hls.min.js') }}"></script>
    <script src="{{ asset_ver('assets/js/telegram-device.js') }}"></script>
    <script src="{{ asset_ver('assets/js/telegram-session.js') }}"></script>
    <script src="{{ asset_ver('assets/js/student-secure-media-player.js') }}"></script>
    <script>
        (function () {
            try {
                if (window.Telegram && Telegram.WebApp) {
                    Telegram.WebApp.ready();
                    Telegram.WebApp.expand();
                    if (typeof Telegram.WebApp.disableVerticalSwipes === 'function') {
                        Telegram.WebApp.disableVerticalSwipes();
                    }
                }
            } catch (e) { /* Mini App host only */ }

            document.addEventListener('keydown', function (e) {
                if (e.key === 'F12' || e.keyCode === 123) e.preventDefault();
                if (e.ctrlKey && e.shiftKey && ['I', 'J', 'C'].indexOf(e.key.toUpperCase()) !== -1) e.preventDefault();
                if (e.ctrlKey && ['U', 'S'].indexOf(e.key.toUpperCase()) !== -1) e.preventDefault();
            });

            var payload = @json($payload);
            var probeUrl = @json($probeUrl);
            var slowMbps = @json($slowMbps);
            var fastMbps = @json($fastMbps);
            var startUrl = @json($startUrl);
            var resolveUrl = @json($resolveUrl);
            var bindUrl = @json($bindUrl ?? '');
            var playerContext = @json($context ?? 'mini');

            function connectionHint() {
                try {
                    var c = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
                    if (!c) return null;
                    if (c.saveData) return 'low';
                    var type = String(c.effectiveType || '');
                    if (type === 'slow-2g' || type === '2g') return 'low';
                    if (type === '3g') return 'auto';
                    if (typeof c.downlink === 'number' && c.downlink > 0) {
                        if (c.downlink < slowMbps) return 'low';
                        if (c.downlink >= fastMbps) return 'high';
                    }
                    return 'auto';
                } catch (e) {
                    return null;
                }
            }

            function probeSpeed() {
                var hinted = connectionHint();
                return fetch(probeUrl, { cache: 'no-store', credentials: 'same-origin' }).then(function (res) {
                    var started = (window.performance && performance.now()) || Date.now();
                    return res.arrayBuffer().then(function (buf) {
                        var elapsed = (((window.performance && performance.now()) || Date.now()) - started) / 1000;
                        var bits = (buf.byteLength || 0) * 8;
                        var mbps = elapsed > 0 ? (bits / elapsed) / 1e6 : 0;
                        if (mbps > 0 && mbps < slowMbps) return 'low';
                        if (mbps >= fastMbps) return hinted === 'low' ? 'auto' : 'high';
                        return hinted || 'auto';
                    });
                }).catch(function () { return hinted || 'auto'; });
            }

            function showError(message) {
                var el = document.getElementById('playerError');
                el.textContent = message || 'تعذّر التشغيل';
                el.classList.add('show');
            }

            function mount(initialQuality) {
                mountSecureMediaPlayer({
                    container: document.getElementById('playerRoot'),
                    resourceId: @json($resource->getRouteKey()),
                    title: @json($resource->title),
                    kind: payload.kind,
                    youtubeId: payload.youtube_id || null,
                    embedUrl: payload.embed_url || null,
                    openUrl: payload.open_url || null,
                    resolveUrl: resolveUrl,
                    startUrl: startUrl,
                    context: playerContext,
                    initialQuality: initialQuality,
                    studentName: @json($watermark),
                    studentPhotoUrl: @json($student->photo_url),
                    csrfToken: document.querySelector('meta[name="csrf-token"]').content,
                    onError: showError,
                });
            }

            var start = function () {
                probeSpeed().then(mount).catch(function () { mount('auto'); });
            };
            if (window.bindTelegramDevice && bindUrl) {
                window.bindTelegramDevice(bindUrl).then(start).catch(function (err) {
                    showError((err && err.message) || 'هذا الحساب مرتبط بجهاز آخر.');
                });
            } else {
                start();
            }
        })();
    </script>
</body>
</html>
