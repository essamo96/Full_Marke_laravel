/**
 * Unified protected media player for student portal.
 * Engines: mp4 / hls (session-token stream), youtube, drive, external.
 */
(function (global) {
  'use strict';

  var LOAD_TIME_STORAGE_KEY = 'lessonVideoAvgLoadMs';
  var QUALITY_KEY = 'smpQuality';
  var QUALITY_MIGRATE_KEY = 'smpQualityV3';
  var RESUME_PREFIX = 'smpResume:';
  var ytApiLoading = null;

  function isMobilePlayer() {
    try {
      return window.matchMedia('(max-width: 1024px), (pointer: coarse)').matches;
    } catch (e) {
      return ('ontouchstart' in window) || (navigator.maxTouchPoints || 0) > 0;
    }
  }

  function isVideoPlaying(video) {
    return !!(video && !video.paused && !video.ended && video.readyState > 2);
  }

  function requestMediaPlay(video) {
    if (!video) return Promise.resolve();
    try {
      var playPromise = video.play();
      if (playPromise && typeof playPromise.catch === 'function') {
        return playPromise.catch(function () {
          var wasMuted = video.muted;
          video.muted = true;
          var retry = video.play();
          if (retry && typeof retry.then === 'function') {
            return retry.then(function () {
              if (!wasMuted) video.muted = false;
            });
          }
        });
      }
    } catch (e) {}
    return Promise.resolve();
  }

  // Our own refusals carry an Arabic `message` (e.g. "file unavailable"); framework defaults are English.
  function failure(res, fallback) {
    return res.json()
      .then(function (body) {
        var message = body && body.message;
        var code = body && body.code;
        if (message && /[\u0600-\u06FF]/.test(message)) {
          if (code && message.indexOf(code) === -1) message = message + ' (' + code + ')';
          return message;
        }
        return null;
      }, function () { return null; })
      .then(function (message) {
        throw new Error(message || fallback);
      });
  }

  function isSessionGone(res, body) {
    if (!res || res.status !== 403) return false;
    var code = body && body.code;
    return code === 'E-SES-01' || code === 'E-SES-02';
  }

  function isWeakConnection() {
    try {
      var conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
      if (!conn) return false;
      if (conn.saveData) return true;
      if (conn.effectiveType && /^(slow-2g|2g|3g)$/i.test(conn.effectiveType)) return true;
      if (typeof conn.downlink === 'number' && conn.downlink > 0 && conn.downlink < 1.5) return true;
    } catch (e) {}
    return false;
  }

  // Always start on 360p unless the student already chose otherwise — Network
  // Information API is often missing on mobile, so "guess weak" is unreliable.
  // V3 migration: older builds defaulted to 480p ("low"), which stutters on weak links.
  function qualityPreference() {
    try {
      if (!localStorage.getItem(QUALITY_MIGRATE_KEY)) {
        localStorage.setItem(QUALITY_MIGRATE_KEY, '1');
        var prev = localStorage.getItem(QUALITY_KEY);
        if (!prev || prev === 'low' || prev === 'auto') {
          localStorage.setItem(QUALITY_KEY, 'saver');
        }
      }
      var stored = localStorage.getItem(QUALITY_KEY);
      if (stored === 'auto') localStorage.setItem(QUALITY_KEY, 'saver');
    } catch (e) {}
    var v = null;
    try { v = localStorage.getItem(QUALITY_KEY); } catch (e) {}
    if (v === 'high' || v === 'low' || v === 'saver') return v;
    return 'saver';
  }

  function saveQualityPreference(v) {
    try { localStorage.setItem(QUALITY_KEY, v); } catch (e) {}
  }

  function resumeKey(id) {
    return RESUME_PREFIX + String(id || '');
  }

  function readResume(id) {
    if (!id) return 0;
    try {
      var raw = localStorage.getItem(resumeKey(id));
      if (!raw) return 0;
      var t = Number(JSON.parse(raw).t);
      return t > 5 ? t : 0;
    } catch (e) {
      return 0;
    }
  }

  function writeResume(id, t) {
    if (!id || !(t > 5)) return;
    try { localStorage.setItem(resumeKey(id), JSON.stringify({ t: Math.floor(t) })); } catch (e) {}
  }

  function clearResume(id) {
    try { localStorage.removeItem(resumeKey(id)); } catch (e) {}
  }

  function ensureStyles() {
    if (document.getElementById('secure-media-player-styles')) return;
    var style = document.createElement('style');
    style.id = 'secure-media-player-styles';
    style.textContent =
      '.smp-root{position:relative;width:100%;height:100%;min-height:220px;background:#000;overflow:hidden;user-select:none;-webkit-user-select:none;}' +
      '.smp-stage{position:absolute;inset:0;}' +
      '.smp-stage video,.smp-stage iframe,#smpYtHost iframe{position:absolute;inset:0;width:100%!important;height:100%!important;border:0;object-fit:contain;}' +
      '#smpYtHost iframe{pointer-events:none!important;}' +
      '.smp-blocker{position:absolute;inset:0;z-index:6;background:transparent;}' +
      '.smp-shield{position:absolute;z-index:8;background:transparent;cursor:not-allowed;}' +
      '.smp-shield-top{top:0;left:0;right:0;height:64px;}' +
      '.smp-shield-tr{top:0;right:0;width:120px;height:80px;}' +
      '.smp-shield-br{right:0;bottom:0;width:150px;height:58px;}' +
      '.smp-shield-bottom{left:0;right:150px;bottom:0;height:14px;}' +
      '.smp-controls{position:absolute;left:0;right:0;bottom:0;z-index:20;display:flex;flex-direction:column;flex-wrap:nowrap;align-items:stretch;gap:8px;padding:12px 12px 14px;background:linear-gradient(180deg,transparent 0%,rgba(0,0,0,.55) 28%,rgba(0,0,0,.92) 100%);color:#fff;font:13px/1.2 Tajawal,system-ui,sans-serif;}' +
      '.smp-ctrl-row{display:flex;align-items:center;justify-content:space-between;gap:8px;width:100%;min-height:44px;}' +
      '.smp-ctrl-cluster{display:flex;align-items:center;gap:6px;min-width:0;}' +
      '.smp-ctrl-row>.smp-ctrl-cluster:first-child{flex-shrink:0;}' +
      '.smp-ctrl-end{margin-inline-start:auto;flex-shrink:1;max-width:58%;overflow-x:auto;scrollbar-width:none;-webkit-overflow-scrolling:touch;}' +
      '.smp-ctrl-end::-webkit-scrollbar{display:none;}' +
      '.smp-controls button{appearance:none;border:0;background:rgba(255,255,255,.14);color:#fff;width:44px;height:44px;border-radius:999px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;touch-action:manipulation;-webkit-tap-highlight-color:transparent;}' +
      '.smp-controls button:hover,.smp-controls button:focus-visible{background:#e6231e;outline:none;}' +
      '.smp-controls button.smp-wide{width:auto;min-height:44px;padding:0 12px;font-size:12px;font-weight:700;}' +
      '.smp-progress-wrap{position:relative;width:100%;flex:none;min-width:0;height:18px;display:flex;align-items:center;direction:ltr;}' +
      '.smp-buffer{position:absolute;left:0;right:0;height:6px;border-radius:999px;background:rgba(255,255,255,.16);overflow:hidden;pointer-events:none;}' +
      '.smp-buffer-fill{position:absolute;left:0;top:0;height:100%;width:0;background:rgba(255,255,255,.42);}' +
      '.smp-played-fill{position:absolute;left:0;top:0;height:100%;width:0;background:#e6231e;z-index:1;border-radius:999px;}' +
      '.smp-progress-wrap.is-preparing .smp-buffer-fill{background:rgba(255,255,255,.78);}' +
      '.smp-progress{position:relative;z-index:2;width:100%;height:6px;border-radius:999px;cursor:pointer;background:transparent;-webkit-appearance:none;appearance:none;}' +
      '.smp-progress::-webkit-slider-runnable-track{height:6px;background:transparent;border:0;}' +
      '.smp-progress::-webkit-slider-thumb{-webkit-appearance:none;width:14px;height:14px;margin-top:-4px;border-radius:50%;background:#fff;box-shadow:0 0 0 2px #e6231e;}' +
      '.smp-progress::-moz-range-track{height:6px;background:transparent;border:0;}' +
      '.smp-progress::-moz-range-thumb{width:14px;height:14px;border:0;border-radius:50%;background:#fff;box-shadow:0 0 0 2px #e6231e;}' +
      '.smp-time{min-width:4.6rem;text-align:start;opacity:.95;font-variant-numeric:tabular-nums;flex-shrink:0;font-size:12px;font-weight:600;letter-spacing:.02em;}' +
      '.smp-quality-wrap{position:relative;flex-shrink:0;display:none;}' +
      '.smp-quality-wrap.on{display:inline-flex;align-items:center;}' +
      '.smp-quality-wrap .smp-wide{min-width:0;font-weight:700;}' +
      '.smp-save-short,.smp-q-short{display:none;}' +
      '.smp-q-caret{margin-inline-start:6px;font-size:9px;opacity:.75;transition:transform .15s ease;}' +
      '.smp-controls button[aria-expanded="true"] .smp-q-caret{transform:rotate(180deg);}' +
      // The menu is a child of .smp-root, not of the button row: the row scrolls
      // sideways on narrow screens (overflow-x), which clipped the menu away.
      '.smp-quality-menu{display:none;position:absolute;box-sizing:border-box;width:200px;max-width:calc(100% - 16px);max-height:calc(100% - 72px);overflow-y:auto;background:rgba(16,15,20,.97);border:1px solid rgba(197,168,128,.28);border-radius:12px;padding:6px;box-shadow:0 12px 32px rgba(0,0,0,.5);color:#fff;font:13px/1.3 Tajawal,system-ui,sans-serif;text-align:start;z-index:26;}' +
      '.smp-quality-menu.open{display:block;}' +
      '.smp-quality-menu button{appearance:none;border:0;background:transparent;color:inherit;font:inherit;width:100%;min-height:40px;padding:6px 10px;border-radius:8px;display:flex;align-items:center;gap:8px;cursor:pointer;touch-action:manipulation;-webkit-tap-highlight-color:transparent;}' +
      '.smp-quality-menu button:hover,.smp-quality-menu button:focus-visible{background:rgba(255,255,255,.12);outline:none;}' +
      '.smp-quality-menu button.active{background:rgba(197,168,128,.22);color:#f3e6c8;}' +
      '.smp-quality-menu button b{font-weight:700;}' +
      '.smp-quality-menu button small{font-size:11px;opacity:.7;}' +
      '.smp-quality-menu button.active::after{content:"✓";margin-inline-start:auto;font-weight:700;}' +
      // Last frame of the old quality, shown until the new one can paint.
      '.smp-stage canvas.smp-freeze{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;background:#000;pointer-events:none;}' +
      '.smp-quality-now{display:none;font-size:11px;opacity:.88;white-space:nowrap;flex-shrink:0;}' +
      '.smp-quality-now.on{display:block;}' +
      '.smp-controls button.smp-save{display:inline-flex;width:auto;padding:0 12px;font-size:12px;font-weight:700;background:rgba(197,168,128,.22);color:#f3e6c8;}' +
      '.smp-controls button.smp-save.is-saved{background:#059669;color:#fff;}' +
      '.smp-controls button.smp-save.is-busy{background:#e6231e;color:#fff;}' +
      '.smp-big-play{position:absolute;top:0;left:0;right:0;bottom:84px;z-index:15;display:flex;align-items:center;justify-content:center;background:transparent;cursor:pointer;border:0;padding:0;touch-action:manipulation;-webkit-tap-highlight-color:transparent;}' +
      '.smp-big-play.hidden{display:none;}' +
      '.smp-big-play span{width:68px;height:68px;border-radius:50%;background:#e6231e;display:flex;align-items:center;justify-content:center;color:#fff;font-size:26px;padding-inline-start:4px;box-shadow:0 8px 28px rgba(0,0,0,.45);}' +
      '.smp-rebuffer{position:absolute;left:0;right:0;top:0;bottom:84px;z-index:18;display:none;align-items:center;justify-content:center;pointer-events:none;}' +
      '.smp-rebuffer.on{display:flex;}' +
      '.smp-rebuffer .smp-spinner{width:64px;height:64px;border-width:4px;background:transparent;box-shadow:0 0 24px rgba(0,0,0,.35);}' +
      '.smp-loading{position:absolute;inset:0;z-index:40;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.6rem;background:rgba(10,10,14,.88);color:#fff;}' +
      '.smp-loading.hidden{display:none;}' +
      '.smp-spinner{width:44px;height:44px;border-radius:50%;border:3px solid rgba(255,255,255,.25);border-top-color:#e6231e;animation:smpSpin .9s linear infinite;}' +
      '.smp-load-time{font-size:1.15rem;font-weight:700;font-variant-numeric:tabular-nums;}' +
      '.smp-load-bar{width:70%;max-width:280px;height:8px;border-radius:999px;background:rgba(255,255,255,.18);overflow:hidden;}' +
      '.smp-load-fill{height:100%;width:0;background:#e6231e;border-radius:999px;transition:width .2s linear;}' +
      '.smp-loading.smp-loading-tap{cursor:pointer;}' +
      '.smp-loading.smp-loading-tap .smp-load-text{text-decoration:underline;}' +
      '.smp-external{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;color:#fff;padding:24px;text-align:center;}' +
      '.smp-external button{appearance:none;border:0;background:linear-gradient(135deg,#c5a880,#a8895f);color:#111;font-weight:700;padding:10px 22px;border-radius:999px;cursor:pointer;}' +
      '.smp-toast{position:absolute;top:12px;left:50%;transform:translateX(-50%);z-index:30;background:rgba(10,10,14,.92);color:#fff;padding:8px 14px;border-radius:999px;font:12px/1.3 system-ui,sans-serif;display:none;white-space:nowrap;}' +
      '.smp-toast.show{display:block;}' +
      '.smp-resume{position:absolute;bottom:58px;inset-inline-end:12px;z-index:22;appearance:none;border:0;background:rgba(230,35,30,.92);color:#fff;font:12px/1.3 system-ui,sans-serif;font-weight:700;padding:8px 14px;border-radius:999px;cursor:pointer;display:none;}' +
      '.smp-resume.show{display:inline-flex;}' +
      '.smp-prep-note{position:absolute;top:12px;inset-inline-start:12px;z-index:22;background:rgba(10,10,14,.82);color:#fff;font:12px/1.3 system-ui,sans-serif;padding:6px 10px;border-radius:8px;display:none;max-width:72%;}' +
      '.smp-prep-note.show{display:block;}' +
      '@keyframes smpSpin{to{transform:rotate(360deg);}}' +
      '.smp-root:fullscreen,.smp-root:-webkit-full-screen{width:100vw;height:100vh;border-radius:0;}' +
      '.modal.video-is-fullscreen .modal-header{display:none!important;}' +
      '@media (max-width:768px){' +
        '.smp-root{min-height:200px;}' +
        '.smp-controls{padding:10px 10px max(12px, env(safe-area-inset-bottom));gap:6px;}' +
        '.smp-ctrl-row{min-height:48px;gap:6px;}' +
        '.smp-controls button{width:44px;height:44px;}' +
        '.smp-controls button.smp-wide,.smp-controls button.smp-save{width:auto;min-height:44px;height:44px;padding:0 10px;font-size:12px;}' +
        '.smp-time{min-width:auto;font-size:12px;}' +
        '.smp-progress-wrap{height:22px;}' +
        '.smp-progress,.smp-buffer{height:8px;}' +
        '.smp-save-full,.smp-q-full{display:none;}' +
        '.smp-save-short,.smp-q-short{display:inline;}' +
        '.smp-q-caret{display:none;}' +
        '.smp-quality-now{display:none!important;}' +
        '.smp-resume{bottom:96px;inset-inline-end:12px;}' +
        '.smp-big-play{bottom:96px;}' +
        '.smp-rebuffer{bottom:96px;}' +
        '.smp-big-play span{width:60px;height:60px;font-size:22px;}' +
        '.smp-ctrl-end{max-width:52%;}' +
      '}' +
      '@media (max-width:380px){' +
        '.smp-controls button[data-act="rewind"],.smp-controls button[data-act="forward"]{display:none;}' +
        '.smp-quality-menu{padding:4px;}' +
        '.smp-quality-menu button{min-height:34px;padding:4px 10px;}' +
      '}' +
      '@media (min-width:769px) and (max-width:1024px){' +
        '.smp-controls button{width:44px;height:44px;}' +
        '.smp-progress-wrap{height:16px;}' +
        '.smp-big-play{bottom:88px;}' +
        '.smp-rebuffer{bottom:88px;}' +
      '}' +
      '@media (prefers-reduced-motion:reduce){.smp-spinner{animation:none;}.smp-load-fill{transition:none;}}';
    document.head.appendChild(style);
  }

  function formatTime(totalSeconds) {
    totalSeconds = Math.max(0, Math.floor(totalSeconds || 0));
    var h = Math.floor(totalSeconds / 3600);
    var m = Math.floor((totalSeconds % 3600) / 60);
    var s = totalSeconds % 60;
    var mm = h > 0 ? String(m).padStart(2, '0') : String(m);
    var ss = String(s).padStart(2, '0');
    return h > 0 ? (h + ':' + mm + ':' + ss) : (mm + ':' + ss);
  }

  function getEstimatedLoadMs() {
    var stored = Number(localStorage.getItem(LOAD_TIME_STORAGE_KEY));
    return stored > 0 ? stored : 2500;
  }

  function recordLoadMs(ms) {
    var previous = Number(localStorage.getItem(LOAD_TIME_STORAGE_KEY));
    var next = previous > 0 ? Math.round(previous * 0.7 + ms * 0.3) : ms;
    localStorage.setItem(LOAD_TIME_STORAGE_KEY, String(next));
  }

  /**
   * Loading overlay. The bar follows real milestones (media type resolved →
   * session issued → playlist parsed → first fragment → enough buffered to
   * start) and only ever moves forward. Between milestones it eases toward the
   * next milestone's ceiling instead of inventing a percentage, so it never
   * races to 88% and then drops back, and a long lecture never reads "2%"
   * when it is ready to play (the old bar divided the buffer by the whole
   * video's duration).
   */
  function mountLoading(container) {
    var el = document.createElement('div');
    el.className = 'smp-loading';
    el.innerHTML =
      '<div class="smp-spinner"></div>' +
      '<div class="smp-load-text">جاري تجهيز المشغّل الآمن...</div>' +
      '<div class="smp-load-time">مرّت 0.0 ثانية</div>' +
      '<div class="smp-load-bar"><div class="smp-load-fill"></div></div>';
    container.appendChild(el);
    var startedAt = Date.now();
    var shown = 0;          // what the bar shows (0..1), never decreases
    var ceiling = 0.12;     // the bar may ease up to here before the next milestone
    var label = 'جاري تجهيز المشغّل الآمن...';
    var done = false;
    var timeEl = el.querySelector('.smp-load-time');
    var fillEl = el.querySelector('.smp-load-fill');
    var textEl = el.querySelector('.smp-load-text');
    // Typical time-to-ready on this device paces the easing between milestones.
    var pace = Math.min(0.3, Math.max(0.1, 1500 / getEstimatedLoadMs() * 0.15));

    function paint() {
      if (done) return;
      var elapsed = Date.now() - startedAt;
      timeEl.textContent = 'مرّت ' + (elapsed / 1000).toFixed(1) + ' ثانية';
      shown = Math.max(shown, shown + (ceiling - shown) * pace);
      fillEl.style.width = Math.round(Math.min(1, shown) * 100) + '%';
      if (elapsed > 8000 && ceiling < 0.9) {
        textEl.textContent = 'اضغط هنا للتشغيل';
        el.classList.add('smp-loading-tap');
      } else {
        textEl.textContent = label;
      }
    }

    var interval = setInterval(paint, 200);
    paint();

    el.addEventListener('click', function () {
      if ((Date.now() - startedAt) < 3500 && !el.classList.contains('smp-loading-tap')) return;
      var video = container.querySelector('video');
      if (video) requestMediaPlay(video);
      api.finish();
    });

    var api = {
      finish: function () {
        if (done) return;
        done = true;
        clearInterval(interval);
        recordLoadMs(Date.now() - startedAt);
        // Let the bar visibly complete before the overlay goes.
        fillEl.style.width = '100%';
        textEl.textContent = 'جاهز';
        setTimeout(function () { el.classList.add('hidden'); }, 220);
        setTimeout(function () { if (el.parentNode) el.remove(); }, 480);
      },
      /** A real milestone: raise the ceiling (never lower it) and optionally relabel. */
      stage: function (ratio, text) {
        if (done) return;
        if (typeof ratio === 'number') ceiling = Math.max(ceiling, Math.min(0.97, ratio));
        if (text) label = text;
        paint();
      },
      /** Readiness once media data arrives: share of the seconds needed to start that are buffered. */
      setProgress: function (ratio) {
        if (done || typeof ratio !== 'number' || ratio <= 0) return;
        ceiling = Math.max(ceiling, 0.75 + 0.22 * Math.min(1, ratio));
        paint();
      },
      destroy: function () {
        done = true;
        clearInterval(interval);
        if (el.parentNode) el.remove();
      },
    };
    return api;
  }

  function mountControls(root, handlers) {
    var big = document.createElement('button');
    big.type = 'button';
    big.className = 'smp-big-play';
    big.setAttribute('aria-label', 'تشغيل');
    big.innerHTML = '<span>▶</span>';
    root.appendChild(big);

    var toast = document.createElement('div');
    toast.className = 'smp-toast';
    root.appendChild(toast);

    var resumeBtn = document.createElement('button');
    resumeBtn.type = 'button';
    resumeBtn.className = 'smp-resume';
    root.appendChild(resumeBtn);

    var prepNote = document.createElement('div');
    prepNote.className = 'smp-prep-note';
    root.appendChild(prepNote);

    var rebuffer = document.createElement('div');
    rebuffer.className = 'smp-rebuffer';
    rebuffer.setAttribute('role', 'status');
    rebuffer.setAttribute('aria-hidden', 'true');
    rebuffer.innerHTML = '<div class="smp-spinner"></div>';
    root.appendChild(rebuffer);

    var bar = document.createElement('div');
    bar.className = 'smp-controls';
    bar.innerHTML =
      '<div class="smp-progress-wrap">' +
        '<div class="smp-buffer"><div data-act="buffer-ranges"></div><div class="smp-played-fill" data-act="played"></div></div>' +
        '<input type="range" class="smp-progress" data-act="seek" min="0" max="1000" value="0" step="1" aria-label="شريط التقدم">' +
      '</div>' +
      '<div class="smp-ctrl-row">' +
        '<div class="smp-ctrl-cluster">' +
          '<button type="button" data-act="play" title="تشغيل / إيقاف" aria-label="تشغيل أو إيقاف">▶</button>' +
          '<button type="button" data-act="rewind" title="تأخير 10 ثوان" aria-label="تأخير عشر ثوان">⏪</button>' +
          '<button type="button" data-act="forward" title="تقديم 10 ثوان" aria-label="تقديم عشر ثوان">⏩</button>' +
          '<div class="smp-time" data-act="time">0:00 / 0:00</div>' +
        '</div>' +
        '<div class="smp-ctrl-cluster smp-ctrl-end">' +
          '<button type="button" data-act="speed" title="سرعة التشغيل" aria-label="سرعة التشغيل">1x</button>' +
          '<div class="smp-quality-wrap" data-act="quality-wrap">' +
            '<button type="button" class="smp-wide" data-act="quality" title="اختيار جودة المشاهدة والحفظ" aria-haspopup="true" aria-expanded="false">' +
              '<span class="smp-q-full"></span><span class="smp-q-short"></span><span class="smp-q-caret" aria-hidden="true">▲</span>' +
            '</button>' +
            '<div class="smp-quality-menu" data-act="quality-menu" dir="rtl" role="menu" aria-label="جودة الفيديو">' +
              '<button type="button" role="menuitemradio" data-q="saver" style="display:none"><b>360p</b><small>إنترنت ضعيف</small></button>' +
              '<button type="button" role="menuitemradio" data-q="low" style="display:none"><b>480p</b><small>توفير البيانات</small></button>' +
              '<button type="button" role="menuitemradio" data-q="high" style="display:none"><b>عالية</b><small>أوضح صورة</small></button>' +
            '</div>' +
          '</div>' +
          '<span class="smp-quality-now" data-act="quality-now"></span>' +
          '<button type="button" class="smp-wide smp-save" data-act="save" title="حفظ داخل حسابك على هذا المتصفح" aria-label="حفظ على حسابي">' +
            '<span class="smp-save-full">حفظ على حسابي</span><span class="smp-save-short">حفظ</span>' +
          '</button>' +
          '<button type="button" data-act="mute" title="كتم" aria-label="كتم الصوت">🔊</button>' +
          '<button type="button" data-act="fs" title="ملء الشاشة داخل المنصة" aria-label="ملء الشاشة">⛶</button>' +
        '</div>' +
      '</div>';
    root.appendChild(bar);

    var playBtn = bar.querySelector('[data-act="play"]');
    var rewindBtn = bar.querySelector('[data-act="rewind"]');
    var forwardBtn = bar.querySelector('[data-act="forward"]');
    var seek = bar.querySelector('[data-act="seek"]');
    var timeEl = bar.querySelector('[data-act="time"]');
    var speedBtn = bar.querySelector('[data-act="speed"]');
    var muteBtn = bar.querySelector('[data-act="mute"]');
    var fsBtn = bar.querySelector('[data-act="fs"]');
    var qualityWrap = bar.querySelector('[data-act="quality-wrap"]');
    var qualityBtn = bar.querySelector('[data-act="quality"]');
    var qualityMenu = bar.querySelector('[data-act="quality-menu"]');
    root.appendChild(qualityMenu);
    var qualityNow = bar.querySelector('[data-act="quality-now"]');
    var saveBtn = bar.querySelector('[data-act="save"]');
    var bufferRanges = bar.querySelector('[data-act="buffer-ranges"]');
    var playedFill = bar.querySelector('[data-act="played"]');
    var progressWrap = bar.querySelector('.smp-progress-wrap');
    var seeking = false;
    var speeds = [1, 1.25, 1.5, 2, 0.5, 0.75];
    var currentSpeedIdx = 0;
    var toastTimer = null;
    var qualityHandler = null;
    var saveHandler = null;

    function setPlaying(isPlaying) {
      playBtn.textContent = isPlaying ? '❚❚' : '▶';
      big.classList.toggle('hidden', isPlaying);
    }

    function setTime(current, duration) {
      if (duration > 0) knownDuration = duration;
      if (seeking) return;
      if (duration > 0) seek.value = String(Math.round((current / duration) * 1000));
      // LTR isolate: in Arabic UI "3:35 / 47:01" otherwise paints as "47:01 / 3:35".
      timeEl.setAttribute('dir', 'ltr');
      timeEl.textContent = formatTime(current) + ' / ' + formatTime(duration);
    }

    function qualityLabel(mode) {
      if (mode === 'saver') return '360p';
      if (mode === 'low') return '480p';
      if (mode === 'high') return 'عالية';
      return '360p';
    }

    function fillPair(btn, fullSel, shortSel, fullText, shortText) {
      var fullEl = btn.querySelector(fullSel);
      var shortEl = btn.querySelector(shortSel);
      if (fullEl && shortEl) {
        fullEl.textContent = fullText;
        shortEl.textContent = shortText;
        return;
      }
      btn.textContent = fullText;
    }

    big.addEventListener('click', function () { handlers.togglePlay(); });
    playBtn.addEventListener('click', function () { handlers.togglePlay(); });
    rewindBtn.addEventListener('click', function () { handlers.seekOffset(-10); });
    forwardBtn.addEventListener('click', function () { handlers.seekOffset(10); });
    speedBtn.addEventListener('click', function () {
      currentSpeedIdx = (currentSpeedIdx + 1) % speeds.length;
      var rate = speeds[currentSpeedIdx];
      speedBtn.textContent = rate + 'x';
      handlers.setSpeed(rate);
    });
    muteBtn.addEventListener('click', function () {
      var muted = handlers.toggleMute();
      muteBtn.textContent = muted ? '🔇' : '🔊';
    });
    fsBtn.addEventListener('click', function () { handlers.toggleFullscreen(); });
    var knownDuration = 0;
    seek.addEventListener('pointerdown', function () { seeking = true; });
    seek.addEventListener('pointercancel', function () { seeking = false; });
    seek.addEventListener('input', function () {
      seeking = true;
      if (knownDuration > 0) {
        timeEl.setAttribute('dir', 'ltr');
        timeEl.textContent = formatTime((Number(seek.value) / 1000) * knownDuration) + ' / ' + formatTime(knownDuration);
      }
    });
    seek.addEventListener('change', function () {
      handlers.seek(Number(seek.value) / 1000);
      seeking = false;
    });
    function setQualityMenuOpen(open) {
      qualityMenu.classList.toggle('open', open);
      qualityBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (!open) return;
      var box = root.getBoundingClientRect();
      var btn = qualityBtn.getBoundingClientRect();
      var left = btn.left - box.left + (btn.width - qualityMenu.offsetWidth) / 2;
      qualityMenu.style.left = Math.max(8, Math.min(left, box.width - qualityMenu.offsetWidth - 8)) + 'px';
      qualityMenu.style.bottom = (box.bottom - btn.top + 8) + 'px';
    }
    qualityBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      setQualityMenuOpen(!qualityMenu.classList.contains('open'));
    });
    function onMenuKey(e) {
      if (e.key !== 'Escape' || !qualityMenu.classList.contains('open')) return;
      e.stopPropagation(); // close the menu, not the whole lesson modal
      setQualityMenuOpen(false);
      qualityBtn.focus();
    }
    root.addEventListener('keydown', onMenuKey);
    qualityMenu.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-q]');
      if (!btn || !qualityHandler) return;
      setQualityMenuOpen(false);
      qualityHandler(btn.getAttribute('data-q'));
    });
    saveBtn.addEventListener('click', function () {
      if (saveHandler) saveHandler();
    });
    function closeQualityMenu() { setQualityMenuOpen(false); }
    document.addEventListener('click', closeQualityMenu);
    window.addEventListener('resize', closeQualityMenu);

    return {
      setPlaying: setPlaying,
      setTime: setTime,
      setMuted: function (muted) { muteBtn.textContent = muted ? '🔇' : '🔊'; },
      setBufferedRanges: function (ranges, duration) {
        if (!(duration > 0)) return;
        var html = '';
        for (var i = 0; i < (ranges ? ranges.length : 0); i++) {
          var start = Math.max(0, ranges[i].start);
          var end = Math.min(duration, ranges[i].end);
          if (end <= start) continue;
          var left = (start / duration) * 100;
          var width = ((end - start) / duration) * 100;
          html += '<div class="smp-buffer-fill" style="left:' + left.toFixed(2) + '%;width:' + width.toFixed(2) + '%"></div>';
        }
        if (bufferRanges._lastHtml === html) return;
        bufferRanges._lastHtml = html;
        bufferRanges.innerHTML = html;
      },
      setPlayedRatio: function (ratio) {
        playedFill.style.width = Math.max(0, Math.min(100, ratio * 100)) + '%';
      },
      setPreparing: function (on) {
        progressWrap.classList.toggle('is-preparing', !!on);
      },
      setBuffering: function (on) {
        rebuffer.classList.toggle('on', !!on);
        rebuffer.setAttribute('aria-hidden', on ? 'false' : 'true');
        if (on) rebuffer.setAttribute('aria-label', 'جاري تحميل استمرار الفيديو');
        else rebuffer.removeAttribute('aria-label');
      },
      enableHls: function (api) {
        qualityHandler = api && api.onQuality;
        if (api && api.onSave) saveHandler = api.onSave;
        saveBtn.classList.add('on');
        this.setQualityUi(qualityPreference(), null);
        if (api && api.saved) this.setSaveState('saved');
      },
      enableSave: function (api) {
        saveHandler = api && api.onSave;
        saveBtn.classList.add('on');
        this.setSaveState(api && api.saved ? 'saved' : 'idle');
      },
      setAvailableQualities: function (list, selected) {
        var allowed = list || [];
        // Nothing to choose from with a single rendition: no button at all.
        qualityWrap.classList.toggle('on', allowed.length > 1);
        if (allowed.length < 2) setQualityMenuOpen(false);
        qualityMenu.querySelectorAll('[data-q]').forEach(function (btn) {
          var q = btn.getAttribute('data-q');
          var on = allowed.indexOf(q) !== -1;
          btn.style.display = on ? '' : 'none';
          btn.disabled = false;
        });
        this.setQualityUi(selected, null);
      },
      setSaverAvailable: function (yes) {
        var btn = qualityMenu.querySelector('[data-q="saver"]');
        if (!btn) return;
        btn.style.display = yes ? '' : 'none';
      },
      setHighAvailable: function (yes) {
        var btn = qualityMenu.querySelector('[data-q="high"]');
        if (!btn) return;
        btn.disabled = !yes;
        btn.title = yes ? 'جودة عالية' : 'الجودة العالية تُضاف تلقائياً بعد اكتمال التحويل';
      },
      setQualityUi: function (mode, currentName) {
        var label = qualityLabel(mode);
        fillPair(qualityBtn, '.smp-q-full', '.smp-q-short', 'الجودة: ' + label, label);
        qualityMenu.querySelectorAll('[data-q]').forEach(function (btn) {
          var current = btn.getAttribute('data-q') === mode;
          btn.classList.toggle('active', current);
          btn.setAttribute('aria-checked', current ? 'true' : 'false');
        });
        if (mode === 'auto' && currentName) {
          qualityNow.textContent = currentName;
          qualityNow.classList.add('on');
        } else {
          qualityNow.textContent = '';
          qualityNow.classList.remove('on');
        }
      },
      setSaveState: function (state) {
        saveBtn.disabled = state === 'busy';
        saveBtn.classList.toggle('is-saved', state === 'saved');
        saveBtn.classList.toggle('is-busy', state === 'busy');
        if (state === 'saved') {
          fillPair(saveBtn, '.smp-save-full', '.smp-save-short', 'محفوظ على حسابي', 'محفوظ');
        } else if (state === 'busy') {
          fillPair(saveBtn, '.smp-save-full', '.smp-save-short', 'جاري الحفظ…', '…');
        } else {
          fillPair(saveBtn, '.smp-save-full', '.smp-save-short', 'حفظ على حسابي', 'حفظ');
        }
      },
      setPrepNote: function (text) {
        if (!text) {
          prepNote.classList.remove('show');
          prepNote.textContent = '';
          return;
        }
        prepNote.textContent = text;
        prepNote.classList.add('show');
      },
      showResume: function (seconds, onClick) {
        if (!(seconds > 5)) {
          resumeBtn.classList.remove('show');
          return;
        }
        resumeBtn.textContent = 'متابعة من ' + formatTime(seconds);
        resumeBtn.classList.add('show');
        resumeBtn.onclick = function () {
          resumeBtn.classList.remove('show');
          if (onClick) onClick(seconds);
        };
      },
      hideResume: function () { resumeBtn.classList.remove('show'); },
      showToast: function (text, sticky) {
        toast.textContent = text || '';
        toast.classList.add('show');
        if (toastTimer) clearTimeout(toastTimer);
        if (!sticky) {
          toastTimer = setTimeout(function () { toast.classList.remove('show'); }, 4000);
        }
      },
      hideToast: function () {
        toast.classList.remove('show');
        if (toastTimer) clearTimeout(toastTimer);
      },
      destroy: function () {
        if (toastTimer) clearTimeout(toastTimer);
        document.removeEventListener('click', closeQualityMenu);
        window.removeEventListener('resize', closeQualityMenu);
        root.removeEventListener('keydown', onMenuKey);
        qualityMenu.remove();
        big.remove();
        bar.remove();
        rebuffer.remove();
        toast.remove();
        resumeBtn.remove();
        prepNote.remove();
      },
    };
  }

  function bindStageFullscreen(root) {
    var modal = root.closest('.modal');
    function onFsChange() {
      var fsEl = document.fullscreenElement || document.webkitFullscreenElement;
      if (modal) modal.classList.toggle('video-is-fullscreen', fsEl === root);
    }
    document.addEventListener('fullscreenchange', onFsChange);
    document.addEventListener('webkitfullscreenchange', onFsChange);
    return {
      toggle: function () {
        var fsEl = document.fullscreenElement || document.webkitFullscreenElement;
        if (fsEl) {
          var exit = document.exitFullscreen || document.webkitExitFullscreen;
          if (exit) exit.call(document);
          return;
        }
        var req = root.requestFullscreen || root.webkitRequestFullscreen;
        if (req) req.call(root).catch(function () {});
      },
      destroy: function () {
        document.removeEventListener('fullscreenchange', onFsChange);
        document.removeEventListener('webkitfullscreenchange', onFsChange);
        if (modal) modal.classList.remove('video-is-fullscreen');
      },
    };
  }

  function applyPageDeterrents(root) {
    function onCtx(e) { e.preventDefault(); }
    function onDrag(e) { e.preventDefault(); }
    function onVis() {
      if (!document.hidden) return;
      root.dispatchEvent(new CustomEvent('smp:visibility-hide'));
    }
    root.addEventListener('contextmenu', onCtx);
    root.addEventListener('dragstart', onDrag);
    document.addEventListener('visibilitychange', onVis);
    return function () {
      root.removeEventListener('contextmenu', onCtx);
      root.removeEventListener('dragstart', onDrag);
      document.removeEventListener('visibilitychange', onVis);
    };
  }

  function startPlaybackSession(opts) {
    return fetch(opts.startUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-CSRF-TOKEN': opts.csrfToken, 'Accept': 'application/json' },
    }).then(function (res) {
      if (!res.ok) return failure(res, 'تعذّر بدء التشغيل');
      return res.json();
    });
  }

  function attachHeartbeat(opts, getUrl, onExpired, onTick) {
    var timer = null;
    function beat() {
      var url = typeof getUrl === 'function' ? getUrl() : getUrl;
      if (!url) return;
      fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-CSRF-TOKEN': opts.csrfToken, 'Accept': 'application/json' },
      }).then(function (res) {
        if (res.status === 403) {
          return res.json().then(function (body) {
            if (isSessionGone(res, body) && onExpired) onExpired();
          }, function () {
            if (onExpired) onExpired();
          });
        }
        if (!res.ok || !onTick) return;
        return res.json().then(function (body) { onTick(body); }).catch(function () {});
      }).catch(function () {});
    }
    return {
      start: function (seconds) {
        var ms = Math.max(60, Number(seconds) || 120) * 1000;
        if (timer) clearInterval(timer);
        timer = setInterval(beat, ms);
      },
      stop: function () {
        if (timer) { clearInterval(timer); timer = null; }
      },
    };
  }

  function attachResume(video, resourceId, ui) {
    var saved = readResume(resourceId);
    var shown = false;
    if (saved > 5) {
      ui.controls.showResume(saved, function (t) {
        if (video.duration && t < video.duration - 2) video.currentTime = t;
        ui.controls.hideResume();
      });
      shown = true;
    }
    var persist = setInterval(function () {
      if (video.duration && video.currentTime > 5 && video.currentTime < video.duration - 2) {
        writeResume(resourceId, video.currentTime);
      }
    }, 5000);
    video.addEventListener('ended', function () { clearResume(resourceId); ui.controls.hideResume(); });
    return function () { clearInterval(persist); };
  }

  function bufferedRanges(video) {
    var out = [];
    try {
      var ranges = video.buffered;
      if (!ranges) return out;
      for (var i = 0; i < ranges.length; i++) {
        out.push({ start: ranges.start(i), end: ranges.end(i) });
      }
    } catch (e) {}
    return out;
  }

  function bufferedEnd(video) {
    try {
      var ranges = video.buffered;
      if (!ranges || !ranges.length) return 0;
      var t = video.currentTime || 0;
      for (var i = 0; i < ranges.length; i++) {
        if (ranges.start(i) <= t + 0.3 && ranges.end(i) >= t) return ranges.end(i);
      }
      return t;
    } catch (e) {
      return 0;
    }
  }

  // Seconds buffered ahead of the playhead that count as "ready to start".
  // Start quickly (YouTube-style). The rest of the cushion fills while playing.
  var READY_AHEAD_SECONDS = isWeakConnection() ? 6 : 2;
  var START_AHEAD_SECONDS = isWeakConnection() ? 3 : 1;

  function hasStartBuffer(video) {
    if (!video || video.readyState < 3) return false;
    var duration = video.duration;
    if (!duration || !isFinite(duration)) return video.readyState >= 4;
    var ahead = Math.max(0, bufferedEnd(video) - (video.currentTime || 0));
    var remaining = Math.max(0, duration - (video.currentTime || 0));
    if (remaining <= 0.4) return true;
    return ahead + 0.05 >= Math.min(START_AHEAD_SECONDS, remaining);
  }

  function tryAutoStart(video, ui) {
    if (!hasStartBuffer(video)) return;
    if (ui.loader) ui.loader.finish();
    if (ui.autoStartAttempted || isMobilePlayer()) return;
    ui.autoStartAttempted = true;
    if (video.paused && !video.ended) requestMediaPlay(video);
  }

  /**
   * Center spinner while playback is waiting on data (YouTube-style).
   * A user pause does not show it. Seeking shows it immediately.
   */
  function bindPlaybackStall(video, ui) {
    var timer = null;
    function hide() {
      if (timer) { clearTimeout(timer); timer = null; }
      ui.controls.setBuffering(false);
    }
    function showSoon(immediate) {
      if (video.ended) return;
      if (!immediate && timer) return;
      if (timer) { clearTimeout(timer); timer = null; }
      function paint() {
        timer = null;
        if (video.ended) return;
        if (video.paused && !video.seeking) return;
        if (!immediate && video.readyState >= 3 && !video.seeking) return;
        ui.controls.setBuffering(true);
      }
      if (immediate) paint();
      // A gap between two segments fires "waiting" for a moment. Only show the
      // spinner when playback is actually out of data.
      else timer = setTimeout(function () {
        var ahead = 0;
        try { ahead = Math.max(0, (function () {
          var ranges = video.buffered;
          var t = video.currentTime || 0;
          if (!ranges) return 0;
          for (var i = 0; i < ranges.length; i++) {
            if (ranges.start(i) <= t + 0.3 && ranges.end(i) >= t) return ranges.end(i) - t;
          }
          return 0;
        })()); } catch (e) {}
        if (ahead > 0.2) return;
        paint();
      }, 1400);
    }
    video.addEventListener('waiting', function () { showSoon(false); });
    video.addEventListener('stalled', function () { showSoon(false); });
    video.addEventListener('seeking', function () {
      var t = video.currentTime || 0;
      var ranges = video.buffered;
      if (ranges) {
        for (var i = 0; i < ranges.length; i++) {
          if (ranges.start(i) - 0.4 <= t && ranges.end(i) >= t) {
            hide();
            return;
          }
        }
      }
      showSoon(false);
    });
    video.addEventListener('seeked', function () {
      if (video.paused || video.readyState >= 3) hide();
    });
    video.addEventListener('playing', hide);
    video.addEventListener('canplay', function () {
      if (!video.seeking) hide();
    });
    video.addEventListener('pause', function () {
      if (!video.seeking) hide();
    });
    video.addEventListener('ended', hide);
    return hide;
  }

  function makeVideoEl(stage) {
    var video = document.createElement('video');
    video.playsInline = true;
    video.setAttribute('playsinline', '');
    video.setAttribute('webkit-playsinline', 'true');
    video.setAttribute('preload', 'auto');
    video.setAttribute('controlsList', 'nodownload noremoteplayback');
    video.setAttribute('disablePictureInPicture', 'true');
    video.disablePictureInPicture = true;
    video.removeAttribute('controls');
    stage.appendChild(video);
    return video;
  }

  function bindCommonVideo(root, video, ui, resourceId) {
    var poll = setInterval(function () {
      // The element is empty for a moment while the quality changes; keep the
      // last time / progress on screen instead of flashing 0:00.
      if (ui.switchingQuality) return;
      var duration = video.duration || 0;
      ui.controls.setTime(video.currentTime || 0, duration);
      if (duration > 0) {
        var end = bufferedEnd(video);
        var played = video.currentTime || 0;
        // A fully saved copy is on this device: show the whole bar as available.
        ui.controls.setPlayedRatio(ui.savedFull ? 1 : played / duration);
        ui.controls.setBufferedRanges(ui.savedFull ? [{ start: 0, end: duration }] : bufferedRanges(video), duration);
        var ahead = Math.max(0, end - played);
        var remain = Math.max(0, duration - played);
        var pauseGoal = isWeakConnection() ? 20 : 30;
        ui.controls.setPreparing(video.paused && !video.ended && remain > 1.2 && ahead + 0.75 < Math.min(pauseGoal, remain));
        if (ui.loader && ui.loader.setProgress) {
          ui.loader.setProgress(Math.min(1, ahead / Math.min(READY_AHEAD_SECONDS, duration)));
        }
        tryAutoStart(video, ui);
      }
    }, 400);
    var hideStall = bindPlaybackStall(video, ui);
    video.addEventListener('play', function () {
      ui.controls.setPlaying(true);
      if (ui.syncBufferTarget) ui.syncBufferTarget(false);
    });
    video.addEventListener('seeked', function () {
      if (ui.syncBufferTarget) ui.syncBufferTarget(!!video.paused);
    });
    video.addEventListener('pause', function () {
      ui.controls.setPlaying(false);
      if (root._smpHidePause) {
        root._smpHidePause = false;
        ui.controls.setPreparing(false);
        return;
      }
      if (!video.ended && ui.syncBufferTarget) ui.syncBufferTarget(true);
    });
    video.addEventListener('ended', function () { ui.controls.setPlaying(false); });
    root.addEventListener('smp:visibility-hide', function () {
      root._smpHidePause = true;
      video.pause();
    });
    var stopResume = attachResume(video, resourceId, ui);
    return function () {
      clearInterval(poll);
      hideStall();
      stopResume();
    };
  }

  function engineMp4(root, opts, ui) {
    ui.loader.stage(0.3, 'جاري التحقق من جلسة التشغيل…');
    return startPlaybackSession(opts).then(function (data) {
      if (!data) throw new Error('تعذّر بدء التشغيل');
      ui.loader.stage(0.45, 'جاري تجهيز البث…');
      if (data.kind === 'hls' && data.master_url) {
        return engineHls(root, opts, ui, data);
      }
      if (!data.stream_url) throw new Error('تعذّر بدء التشغيل');
      return engineProgressiveMp4(root, opts, ui, data);
    });
  }

  function engineProgressiveMp4(root, opts, ui, data) {
    var video = makeVideoEl(opts.stage);
    var destroyed = false;
    var session = data;
    var heartbeat = attachHeartbeat(opts, function () { return session.heartbeat_url; }, function () {
      silentRestart();
    });

    function silentRestart() {
      startPlaybackSession(opts).then(function (next) {
        if (destroyed || !next || !next.stream_url) return;
        var t = video.currentTime || 0;
        session = next;
        video.src = next.stream_url;
        video.addEventListener('loadedmetadata', function once() {
          video.removeEventListener('loadedmetadata', once);
          if (t > 1) video.currentTime = t;
          video.play().catch(function () {});
        });
      }).catch(function () {});
    }

    video.src = data.stream_url;
    video.load();
    function readyMp4() {
      tryAutoStart(video, ui);
    }
    video.addEventListener('canplay', readyMp4);
    video.addEventListener('playing', function () { ui.loader.finish(); });
    video.addEventListener('error', function () {
      if (!destroyed && opts.onError) opts.onError('تعذّر تشغيل الفيديو');
    });
    var unbind = bindCommonVideo(root, video, ui, opts.resourceId);
    heartbeat.start(data.heartbeat_interval || 120);
    ui.controls.setPrepNote(
      data.adaptive_preparing ? 'الجودة الأصلية — جاري تجهيز البث المتدرج' : ''
    );

    return {
      togglePlay: function () {
        if (isVideoPlaying(video)) video.pause();
        else requestMediaPlay(video);
      },
      toggleMute: function () {
        video.muted = !video.muted;
        return video.muted;
      },
      seek: function (ratio) {
        if (!video.duration) return;
        video.currentTime = ratio * video.duration;
      },
      seekOffset: function (seconds) {
        if (!video.duration) return;
        video.currentTime = Math.max(0, Math.min(video.duration, video.currentTime + seconds));
      },
      setSpeed: function (rate) {
        video.playbackRate = rate;
      },
      destroy: function () {
        destroyed = true;
        heartbeat.stop();
        unbind();
        video.pause();
        video.removeAttribute('src');
        video.load();
        video.remove();
      },
    };
  }

  function hlsPlayerConfig(initialQuality) {
    var mobile = isMobilePlayer();
    // Touch screens are not slow networks. Treating them as weak held playback
    // for a long refill and showed the spinner on a fast connection.
    var weak = isWeakConnection();
    return {
      enableWorker: !mobile,
      // Always start on the lowest rendition for fast first frame on weak links;
      // applyHlsQuality() switches up if the student chose high or ABR confirms speed.
      startLevel: 0,
      abrEwmaDefaultEstimate: 120000,
      abrBandWidthFactor: 0.65,
      abrBandWidthUpFactor: 0.35,
      abrMaxWithRealBitrate: true,
      capLevelToPlayerSize: true,
      testBandwidth: false,
      startFragPrefetch: true,
      autoStartLoad: true,
      // A short runway. Downloading many minutes at once queues segments
      // ahead of the one the picture needs, and playback stutters.
      maxBufferLength: weak ? 20 : 30,
      maxMaxBufferLength: weak ? 40 : 60,
      backBufferLength: weak ? 12 : 30,
      maxBufferHole: 0.5,
      nudgeMaxRetry: 8,
      maxStarvationDelay: weak ? 8 : 4,
      maxLoadingDelay: weak ? 8 : 4,
      fragLoadingTimeOut: 60000,
      manifestLoadingTimeOut: 30000,
      levelLoadingTimeOut: 30000,
      fragLoadingMaxRetry: 10,
      fragLoadingRetryDelay: 1200,
      fragLoadingMaxRetryTimeout: 20000,
      manifestLoadingMaxRetry: 8,
      levelLoadingMaxRetry: 8,
      xhrSetup: function (xhr) {
        xhr.withCredentials = true;
      },
    };
  }

  function levelHeight(level) {
    return (level && (level.height || (level.attrs && Number(level.attrs.RESOLUTION && level.attrs.RESOLUTION.split('x')[1])))) || 0;
  }

  function levelName(level) {
    var h = levelHeight(level);
    if (h && h <= 360) return 'إنترنت ضعيف 360p';
    if (h && h <= 480) return 'توفير البيانات 480p';
    if (h) return 'جودة عالية';
    return '';
  }

  function hasSaverLevel(levels) {
    if (!levels || levels.length < 2) return false;
    for (var i = 0; i < levels.length; i++) {
      var h = levelHeight(levels[i]);
      if (h > 0 && h <= 360) return true;
    }
    return false;
  }

  function applyHlsQuality(hls, mode) {
    if (!hls) return;
    if (mode === 'auto') {
      // On weak / mobile links, lock to the lowest level — ABR upgrades cause
      // rebuffer storms. Strong desktop links may use ABR from the bottom.
      if (isWeakConnection() || isMobilePlayer()) {
        hls.currentLevel = 0;
        hls.nextLevel = 0;
        hls.loadLevel = 0;
        try { hls.autoLevelCapping = 0; } catch (e) {}
        return;
      }
      hls.currentLevel = -1;
      hls.nextLevel = -1;
      try { hls.autoLevelCapping = -1; } catch (e) {}
      return;
    }
    var levels = hls.levels || [];
    if (!levels.length) return;
    var idx = 0;
    if (mode === 'high') {
      idx = Math.max(0, levels.length - 1);
    } else if (mode === 'saver') {
      idx = 0;
    } else {
      // 'low' targets 480p when available, otherwise falls back to lowest level
      idx = 0;
      for (var i = 0; i < levels.length; i++) {
        var h = levelHeight(levels[i]);
        if (h > 360 && h <= 480) { idx = i; break; }
        if (h > 0 && h <= 480) idx = i;
      }
    }
    hls.currentLevel = idx;
    hls.loadLevel = idx;
    try { hls.autoLevelCapping = idx; } catch (e) {}
  }

  function engineHls(root, opts, ui, data) {
    var video = makeVideoEl(opts.stage);
    var destroyed = false;
    var session = data;
    var hls = null;
    var mediaRecovered = false;
    var refreshing = false;
    var nativeMode = false;
    var nativeMasterText = '';
    var saving = false;
    var shelfApi = global.StudentHlsShelf;
    // A lecture stored in "التنزيلات" is played from its saved rendition's own
    // playlist: no master playlist round trip, and hls.js has a single level, so
    // its bandwidth estimator (which sees cache hits as near-instant loads)
    // cannot switch away to the other rendition and stream it from the network.
    // Only hls.js (MSE) can read the saved segments; Safari's native HLS cannot.
    var mseHls = !!(global.Hls && global.Hls.isSupported());
    var savedQ = mseHls && shelfApi && shelfApi.savedQuality ? shelfApi.savedQuality(opts.resourceId) : null;
    var pinnedSaved = !!savedQ;
    ui.savedFull = pinnedSaved;
    ui.syncBufferTarget = function (paused) {
      if (destroyed || !hls || video.ended) return;
      var weak = isWeakConnection();
      hls.config.maxBufferLength = weak ? 20 : 30;
      hls.config.maxMaxBufferLength = weak ? 40 : 60;
      hls.config.backBufferLength = weak ? 12 : 30;
      if (!paused) return;
      var remain = Math.max(0, (video.duration || 0) - (video.currentTime || 0));
      var goal = Math.min(remain || 90, weak ? 45 : 90);
      hls.config.maxBufferLength = Math.max(30, goal);
      hls.config.maxMaxBufferLength = Math.max(60, goal);
      try { hls.startLoad(); } catch (e) {}
    };
    var unbind = bindCommonVideo(root, video, ui, opts.resourceId);

    function variantUrl(s, q) {
      if (s.variant_urls && s.variant_urls[q]) return s.variant_urls[q];
      return String(s.master_url).replace('/hls/master.m3u8', '/hls/' + q + '/index.m3u8');
    }

    function sessionHasRendition(s, q) {
      return !!(s && (
        (s.hls_renditions && s.hls_renditions.indexOf(q) !== -1)
        || (s.variant_urls && s.variant_urls[q])
      ));
    }

    // Fixed qualities load a single variant playlist (no ABR ladder). That stops
    // hls.js from upgrading into 480p/1080p mid-play on a weak link.
    function sourceUrl(s) {
      if (pinnedSaved) return variantUrl(s, savedQ);
      var mode = currentMode();
      if (mode === 'saver') {
        if (sessionHasRendition(s, 'saver')) return variantUrl(s, 'saver');
        if (sessionHasRendition(s, 'low')) return variantUrl(s, 'low');
      }
      if (mode === 'low' && sessionHasRendition(s, 'low')) return variantUrl(s, 'low');
      if (mode === 'high' && sessionHasRendition(s, 'high')) return variantUrl(s, 'high');
      return s.master_url;
    }

    function leaveSavedCopy() {
      pinnedSaved = false;
      ui.savedFull = false;
    }

    function heartbeatUrl() { return session && session.heartbeat_url; }
    var highPoll = null;
    var highAttached = !!(session.hls_renditions && session.hls_renditions.indexOf('high') !== -1)
      || !!(session.variant_urls && session.variant_urls.high);

    function promoteHighIfNeeded() {
      if (pinnedSaved || destroyed) return;
      highAttached = true;
      if (highPoll) { clearInterval(highPoll); highPoll = null; }
      updateQualityUi();
    }

    var heartbeat = attachHeartbeat(opts, heartbeatUrl, function () { silentRestart(); }, function (body) {
      if (!body || !body.hls_renditions) return;
      session.hls_renditions = body.hls_renditions;
      if (body.hls_renditions.indexOf('high') !== -1) promoteHighIfNeeded();
      updateQualityUi();
    });

    var sessionQuality = (opts.initialQuality === 'saver' || opts.initialQuality === 'low' || opts.initialQuality === 'high' || opts.initialQuality === 'auto')
      ? opts.initialQuality
      : null;
    function listQualities() {
      var order = ['saver', 'low', 'high'];
      var out = [];
      for (var i = 0; i < order.length; i++) {
        if (sessionHasRendition(session, order[i])) out.push(order[i]);
      }
      if (!out.length) out.push('low');
      return out;
    }

    function currentMode() {
      var avail = listQualities();
      if (sessionQuality && avail.indexOf(sessionQuality) !== -1) return sessionQuality;
      var want = qualityPreference();
      var picked = avail.indexOf(want) !== -1 ? want : avail[0];
      sessionQuality = picked;
      return picked;
    }

    function hasSaverRendition() {
      if (hls && hasSaverLevel(hls.levels)) return true;
      return !!(session.hls_renditions && session.hls_renditions.indexOf('saver') !== -1)
        || !!(session.variant_urls && session.variant_urls.saver);
    }

    function updateQualityUi() {
      var avail = listQualities();
      var mode = currentMode();
      if (pinnedSaved && avail.indexOf(savedQ) !== -1) mode = savedQ;
      ui.controls.setAvailableQualities(avail, mode);
    }

    function silentRestart() {
      if (destroyed || refreshing) return;
      refreshing = true;
      var t = video.currentTime || 0;
      ui.controls.showToast('جاري إعادة الاتصال…', true);
      startPlaybackSession(opts).then(function (next) {
        if (destroyed || !next) return;
        session = next;
        if (next.kind === 'hls' && next.master_url) {
          attachSource(sourceUrl(next), t);
        } else if (next.stream_url) {
          if (hls) { try { hls.destroy(); } catch (e) {} hls = null; }
          video.src = next.stream_url;
        }
        ui.controls.hideToast();
      }).catch(function () {
        ui.controls.showToast('جاري إعادة الاتصال…', true);
      }).then(function () {
        refreshing = false;
      });
    }

    // A quality change in progress: { at, play, rate, freeze }.
    var pending = null;

    // Swap to another rendition at the same second, keeping play/pause and speed.
    // The element is emptied by the new source, so its last frame stays on top
    // until the new rendition can paint.
    function beginSwitch(play) {
      var from = pending || { at: video.currentTime || 0, rate: video.playbackRate || 1, freeze: freezeFrame() };
      pending = { at: from.at, rate: from.rate, freeze: from.freeze, play: play };
      ui.switchingQuality = true;
      stallTimes = [];
      return pending;
    }

    function switchSource(url, play) {
      var at = beginSwitch(play).at;
      // Start downloading at the current second, not from the first segment.
      hls.config.startPosition = at;
      attachSource(url, at, play);
    }

    function freezeFrame() {
      if (video.readyState < 2 || !video.videoWidth) return null;
      try {
        var canvas = document.createElement('canvas');
        canvas.className = 'smp-freeze';
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        canvas.getContext('2d').drawImage(video, 0, 0);
        video.parentNode.appendChild(canvas);
        return canvas;
      } catch (e) {
        return null;
      }
    }

    function settleSwitch() {
      if (!pending || video.readyState < 2 || video.seeking || video.currentTime < pending.at - 1) return;
      var done = pending;
      pending = null;
      ui.switchingQuality = false;
      if (hls) hls.config.startPosition = -1;
      video.playbackRate = done.rate;
      if (done.freeze) requestAnimationFrame(function () { done.freeze.remove(); });
    }
    root.addEventListener('smp:visibility-hide', function () {
      if (pending) pending.play = false;
    });
    ['loadeddata', 'seeked', 'canplay', 'playing'].forEach(function (name) {
      video.addEventListener(name, settleSwitch);
    });

    // shouldPlay: true = play, false = stay paused, omitted = play when resuming mid-lecture.
    function attachSource(masterUrl, seekTo, shouldPlay) {
      if (hls) {
        hls.loadSource(masterUrl);
        hls.once(global.Hls.Events.MANIFEST_PARSED, function () {
          if (!pinnedSaved) applyHlsQuality(hls, currentMode());
          if (seekTo > 1) video.currentTime = seekTo;
          var play = pending ? pending.play : (shouldPlay || (shouldPlay !== false && seekTo > 1));
          if (play) video.play().catch(function () {});
          updateQualityUi();
        });
        return;
      }
      video.src = masterUrl;
      video.addEventListener('loadedmetadata', function once() {
        video.removeEventListener('loadedmetadata', once);
        if (seekTo > 1) video.currentTime = seekTo;
        if (shouldPlay || seekTo > 1) video.play().catch(function () {});
      });
    }

    function saveQuality() {
      var mode = currentMode();
      if (mode === 'high') return 'high';
      if (mode === 'saver' && hasSaverRendition()) return 'saver';
      if (mode === 'auto' && isWeakConnection() && hasSaverRendition()) return 'saver';
      return 'low';
    }

    function saveQualityName(q) {
      if (q === 'high') return 'جودة عالية';
      if (q === 'saver') return 'إنترنت ضعيف 360p';
      return 'توفير البيانات';
    }

    function onSave() {
      var shelf = global.StudentHlsShelf;
      if (!shelf || saving) return;
      if (!session.can_save) {
        ui.controls.showToast('حفظ المحاضرة داخل الحساب متاح بعد تسديد الرسوم');
        return;
      }
      if (shelf.has(opts.resourceId)) {
        shelf.forget(opts.resourceId);
        ui.controls.setSaveState('idle');
        ui.controls.setPrepNote('');
        ui.controls.showToast('أُزيلت المحاضرة من حسابك على هذا المتصفح');
        return;
      }
      saving = true;
      ui.controls.setSaveState('busy');
      var q = saveQuality();
      var qName = saveQualityName(q);
      ui.controls.showToast('جاري حفظ نسخة «' + qName + '» على حسابك…', true);
      shelf.save({
        resourceId: opts.resourceId,
        title: opts.title || '',
        quality: q,
        session: session,
        onProgress: function (done, total) {
          ui.controls.setPrepNote('حفظ على حسابك: ' + done + ' / ' + total);
        }
      }).then(function () {
        saving = false;
        ui.controls.setSaveState('saved');
        ui.controls.hideToast();
        ui.controls.setPrepNote('محفوظة بجودة «' + qName + '» — التشغيل من المنصة فقط');
        ui.controls.showToast('حُفظت المحاضرة على حسابك في هذا المتصفح');
      }).catch(function (err) {
        saving = false;
        ui.controls.setSaveState('idle');
        ui.controls.hideToast();
        ui.controls.setPrepNote('');
        ui.controls.showToast((err && err.message) || 'تعذّر الحفظ');
      });
    }

    function onQuality(mode) {
      var avail = listQualities();
      if (avail.indexOf(mode) === -1) return;
      if (!pinnedSaved && mode === currentMode()) {
        updateQualityUi();
        return;
      }
      // A refill pause is ours, not the student's: they were watching.
      var wasPlaying = pending ? pending.play : ((!video.paused && !video.ended) || !!refillTimer);
      sessionQuality = mode;
      saveQualityPreference(mode);
      if (pinnedSaved) {
        if (mode === savedQ || !hls) { updateQualityUi(); return; }
        leaveSavedCopy();
      }
      if (hls) {
        stopRefill();
        ui.controls.showToast('جاري التبديل إلى الجودة المختارة…', true);
        switchSource(sourceUrl(session), wasPlaying);
      } else if (nativeMode) {
        applyNativeQuality(mode, wasPlaying);
      }
      updateQualityUi();
    }

    // play: omitted for the first load, otherwise whether to go on playing.
    function applyNativeQuality(mode, play) {
      if (!nativeMasterText || !session.master_url) return;
      if (play !== undefined) beginSwitch(play);
      var url = session.master_url;
      if (mode !== 'auto') {
        var re = mode === 'high' ? /\/hls\/high\// : (mode === 'saver' ? /\/hls\/saver\// : /\/hls\/low\//);
        var matched = '';
        nativeMasterText.split(/\r?\n/).forEach(function (line) {
          if (re.test(line)) matched = line.trim();
        });
        if (!matched && mode === 'saver') {
          nativeMasterText.split(/\r?\n/).forEach(function (line) {
            if (/\/hls\/low\//.test(line)) matched = line.trim();
          });
        }
        if (matched) url = matched;
      }
      video.src = url;
      video.addEventListener('loadedmetadata', function once() {
        video.removeEventListener('loadedmetadata', once);
        if (pending && pending.at > 0) video.currentTime = pending.at;
        if (!pending || pending.play) video.play().catch(function () {});
      });
    }

    ui.controls.enableHls({
      onQuality: onQuality,
      onSave: onSave,
      canSave: true,
      saved: !!(global.StudentHlsShelf && global.StudentHlsShelf.has(opts.resourceId)),
    });
    ui.controls.setSaverAvailable(hasSaverRendition());
    ui.controls.setHighAvailable(pinnedSaved ? savedQ === 'high' : highAttached);
    updateQualityUi();

    var networkRetries = 0;
    var retryTimer = null;
    var stallTimes = [];
    var stallHintShown = false;

    function onOnline() {
      if (destroyed || !hls) return;
      networkRetries = 0;
      if (retryTimer) { clearTimeout(retryTimer); retryTimer = null; }
      ui.controls.showToast('عاد الاتصال — جاري استئناف البث…');
      try { hls.startLoad(); } catch (e) { silentRestart(); }
    }
    window.addEventListener('online', onOnline);

    var refillTimer = null;
    function stopRefill() {
      if (!refillTimer) return;
      clearInterval(refillTimer);
      refillTimer = null;
      ui.controls.setBuffering(false);
    }

    function refillThenResume(needSeconds) {
      if (destroyed || refillTimer) return;
      try { video.pause(); } catch (e) {}
      try { hls.startLoad(); } catch (e) {}
      ui.controls.showToast('الإنترنت ضعيف — جاري تحميل المزيد قبل المتابعة…', true);
      ui.controls.setBuffering(true);
      var need = needSeconds || 18;
      refillTimer = setInterval(function () {
        if (destroyed) {
          clearInterval(refillTimer);
          refillTimer = null;
          return;
        }
        if (pending) return; // still swapping the source: nothing to measure yet
        var ahead = Math.max(0, bufferedEnd(video) - (video.currentTime || 0));
        var remaining = Math.max(0, (video.duration || 0) - (video.currentTime || 0));
        if (ahead + 0.05 >= Math.min(need, remaining) || remaining <= 0.4) {
          stopRefill();
          requestMediaPlay(video);
        }
      }, 400);
    }

    function onRepeatedStall() {
      if (destroyed || pinnedSaved || pending || !hls || video.paused || video.seeking || refillTimer) return;
      var now = Date.now();
      stallTimes.push(now);
      stallTimes = stallTimes.filter(function (t) { return now - t <= 45000; });
      if (stallTimes.length < 3) return;
      var ahead = Math.max(0, bufferedEnd(video) - (video.currentTime || 0));
      if (ahead > 1) return;
      stallTimes = [];

      // Already on the lightest rendition (or there is none): the only help left
      // is a pause to rebuild a cushion. Not on a fast link — it keeps
      // prefetching, and pausing there is what made the spinner appear on 360p.
      var lightest = currentMode() === 'saver';
      if (lightest || !hasSaverRendition()) {
        if (!isWeakConnection()) return;
        refillThenResume(lightest ? 14 : 18);
        if (!lightest) hintSave();
        return;
      }

      // Measured stalls on 480p / high drop to 360p whatever the browser says
      // about the link: Safari and Firefox have no Network Information API.
      // 360p is its own playlist, so the source has to change, not the level.
      sessionQuality = 'saver';
      saveQualityPreference('saver');
      switchSource(sourceUrl(session), false);
      updateQualityUi();
      refillThenResume(12);
      ui.controls.showToast('تم التحويل إلى 360p لاستقرار التشغيل على شبكتك');
      hintSave();
    }

    function hintSave() {
      if (stallHintShown) return;
      stallHintShown = true;
      setTimeout(function () {
        ui.controls.showToast('نصيحة: اضغط «حفظ على حسابك» لتشغيل أوضح عند ضعف الإنترنت');
      }, 1600);
    }
    video.addEventListener('waiting', onRepeatedStall);

    function markReady() {
      tryAutoStart(video, ui);
    }
    video.addEventListener('canplay', markReady);
    video.addEventListener('playing', function () { ui.loader.finish(); });
    var readyWatchdog = setTimeout(function () {
      if (destroyed) return;
      ui.loader.finish();
      if (ui.autoStartAttempted) return; // already started once: a pause since then is the student's
      ui.autoStartAttempted = true;
      if (!isMobilePlayer()) requestMediaPlay(video);
    }, 10000);

    heartbeat.start(data.heartbeat_interval || 120);
    // Polling the master every 15s burns scarce bandwidth on weak/mobile links.
    // Heartbeat already reports new renditions; keep a slow fallback for desktop only.
    if (!pinnedSaved && !highAttached && session.master_url && (session.hls_progress | 0) < 100
        && !isWeakConnection() && !isMobilePlayer()) {
      highPoll = setInterval(function () {
        if (destroyed) return;
        if (hls && (hls.levels || []).length > 1) {
          promoteHighIfNeeded();
          return;
        }
        fetch(session.master_url, {
          credentials: 'same-origin',
          headers: { Accept: 'application/vnd.apple.mpegurl' },
        }).then(function (res) { return res.ok ? res.text() : ''; }).then(function (text) {
          if (destroyed || !text || !/\/hls\/high\//.test(text)) return;
          promoteHighIfNeeded();
        }).catch(function () {});
      }, 60000);
    }

    var Hls = global.Hls;
    if (Hls && Hls.isSupported()) {
      var hlsCfg = hlsPlayerConfig(currentMode());
      // Always wire the Cache Storage loader while logged in so every watched
      // segment is reused on seek/rebuffer — not only after an explicit Save.
      if (global.StudentHlsShelf && Hls.DefaultConfig && Hls.DefaultConfig.loader) {
        hlsCfg.loader = global.StudentHlsShelf.loader(Hls, opts.resourceId);
      }
      if (pinnedSaved) {
        // Local segments cost no data: keep a deeper buffer so seeking nearby is instant.
        hlsCfg.maxBufferLength = 60;
        hlsCfg.maxMaxBufferLength = 120;
      }
      hls = new Hls(hlsCfg);
      hls.attachMedia(video);
      if (pinnedSaved) ui.loader.stage(0.5, 'تشغيل من التنزيلات على هذا الجهاز…');
      hls.on(Hls.Events.MEDIA_ATTACHED, function () {
        if (pending) return; // re-attached by switchSource(), which already loads the new playlist
        hls.loadSource(sourceUrl(session));
      });
      hls.on(Hls.Events.MANIFEST_PARSED, function () {
        ui.loader.stage(0.62, pinnedSaved ? 'تشغيل من التنزيلات على هذا الجهاز…' : 'جاري تحميل أول جزء من الفيديو…');
        ui.controls.setSaverAvailable(hasSaverRendition());
        if (!pinnedSaved) applyHlsQuality(hls, currentMode());
        if ((hls.levels || []).length > 1) promoteHighIfNeeded();
        else ui.controls.setHighAvailable(pinnedSaved ? savedQ === 'high' : false);
        updateQualityUi();
        // Playback starts only after a short buffer exists, so the opening
        // overlay is the wait for that buffer — not a download of the lecture.
      });
      hls.on(Hls.Events.LEVEL_SWITCHED, function () { updateQualityUi(); });
      hls.on(Hls.Events.ERROR, function (_ev, error) {
        if (!error) return;
        if (error.response && error.response.code === 403) {
          silentRestart();
          return;
        }
        if (!error.fatal) return;
        if (error.type === Hls.ErrorTypes.NETWORK_ERROR) {
          ui.controls.showToast('انقطع الاتصال — جاري إعادة المحاولة…', true);
          if (retryTimer) clearTimeout(retryTimer);
          networkRetries++;
          if (networkRetries > 5) {
            networkRetries = 0;
            silentRestart();
            return;
          }
          var delay = Math.min(10000, 1000 * Math.pow(2, networkRetries - 1));
          retryTimer = setTimeout(function () {
            retryTimer = null;
            if (destroyed || !hls) return;
            try { hls.startLoad(); } catch (e) { silentRestart(); }
          }, delay);
          return;
        }
        if (error.type === Hls.ErrorTypes.MEDIA_ERROR) {
          if (!mediaRecovered) {
            mediaRecovered = true;
            try { hls.recoverMediaError(); } catch (e) {}
            return;
          }
        }
        if (opts.onError) opts.onError('تعذّر تشغيل الفيديو');
      });
      hls.on(Hls.Events.FRAG_LOADED, function (_ev, data) {
        networkRetries = 0;
        if (retryTimer) { clearTimeout(retryTimer); retryTimer = null; }
        ui.controls.hideToast();
        if (data && data.frag && data.frag.duration) ui.loader.stage(0.75);
      });
    } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
      nativeMode = true;
      fetch(session.master_url, { credentials: 'same-origin' }).then(function (res) {
        return res.ok ? res.text() : '';
      }).then(function (text) {
        nativeMasterText = text || '';
        applyNativeQuality(currentMode());
      }).catch(function () {
        video.src = session.master_url;
      });
      video.addEventListener('error', function () {
        if (!destroyed) ui.controls.showToast('جاري إعادة الاتصال…', true);
      });
    } else {
      heartbeat.stop();
      unbind();
      video.remove();
      throw new Error('هذا المتصفح لا يدعم تشغيل الفيديو المتدرج');
    }

    return {
      togglePlay: function () {
        if (pending) {
          pending.play = !pending.play;
          if (pending.play) requestMediaPlay(video);
          else video.pause();
          ui.controls.setPlaying(pending.play);
          return;
        }
        if (isVideoPlaying(video)) {
          video.pause();
          return;
        }
        if (hls) {
          try { hls.startLoad(); } catch (e) {}
        }
        requestMediaPlay(video);
      },
      toggleMute: function () {
        video.muted = !video.muted;
        return video.muted;
      },
      seek: function (ratio) {
        if (!video.duration) return;
        video.currentTime = ratio * video.duration;
      },
      seekOffset: function (seconds) {
        if (!video.duration) return;
        video.currentTime = Math.max(0, Math.min(video.duration, video.currentTime + seconds));
      },
      setSpeed: function (rate) {
        video.playbackRate = rate;
      },
      destroy: function () {
        destroyed = true;
        clearTimeout(readyWatchdog);
        if (retryTimer) { clearTimeout(retryTimer); retryTimer = null; }
        if (refillTimer) { clearInterval(refillTimer); refillTimer = null; }
        if (highPoll) { clearInterval(highPoll); highPoll = null; }
        window.removeEventListener('online', onOnline);
        heartbeat.stop();
        if (global.StudentHlsShelf) global.StudentHlsShelf.abort(opts.resourceId);
        unbind();
        if (hls) {
          try { hls.destroy(); } catch (e) {}
          hls = null;
        }
        video.pause();
        video.removeAttribute('src');
        video.load();
        video.remove();
      },
    };
  }

  function loadYoutubeApi() {
    if (global.YT && global.YT.Player) return Promise.resolve();
    if (ytApiLoading) return ytApiLoading;
    ytApiLoading = new Promise(function (resolve) {
      var prev = global.onYouTubeIframeAPIReady;
      global.onYouTubeIframeAPIReady = function () {
        if (typeof prev === 'function') prev();
        resolve();
      };
      var tag = document.createElement('script');
      tag.src = 'https://www.youtube.com/iframe_api';
      document.head.appendChild(tag);
    });
    return ytApiLoading;
  }

  function engineYoutube(root, opts, ui, youtubeId) {
    var host = document.createElement('div');
    host.id = 'smpYtHost';
    host.style.cssText = 'position:absolute;inset:0;';
    var frame = document.createElement('div');
    frame.id = 'smpYtFrame_' + Math.random().toString(36).slice(2);
    host.appendChild(frame);
    opts.stage.appendChild(host);

    var blocker = document.createElement('div');
    blocker.className = 'smp-blocker';
    opts.stage.appendChild(blocker);

    ['smp-shield-top', 'smp-shield-tr', 'smp-shield-br', 'smp-shield-bottom'].forEach(function (cls) {
      var s = document.createElement('div');
      s.className = 'smp-shield ' + cls;
      opts.stage.appendChild(s);
    });

    var player = null;
    var poll = null;
    var hardenTimer = null;

    function harden() {
      var iframe = host.querySelector('iframe');
      if (!iframe) return;
      iframe.style.pointerEvents = 'none';
      iframe.setAttribute('tabindex', '-1');
      iframe.removeAttribute('allowfullscreen');
    }

    return loadYoutubeApi().then(function () {
      return new Promise(function (resolve, reject) {
        player = new YT.Player(frame.id, {
          width: '100%',
          height: '100%',
          videoId: youtubeId,
          host: 'https://www.youtube-nocookie.com',
          playerVars: {
            autoplay: 0,
            controls: 0,
            disablekb: 1,
            fs: 0,
            iv_load_policy: 3,
            modestbranding: 1,
            playsinline: 1,
            rel: 0,
            cc_load_policy: 0,
            enablejsapi: 1,
            origin: window.location.origin,
          },
          events: {
            onReady: function () {
              ui.loader.finish();
              harden();
              hardenTimer = setInterval(harden, 1000);
              poll = setInterval(function () {
                if (!player || typeof player.getCurrentTime !== 'function') return;
                ui.controls.setTime(player.getCurrentTime() || 0, player.getDuration() || 0);
              }, 400);
              ui.controls.setPlaying(false);
              resolve({
                togglePlay: function () {
                  var state = player.getPlayerState();
                  if (state === YT.PlayerState.PLAYING) player.pauseVideo();
                  else player.playVideo();
                },
                toggleMute: function () {
                  if (player.isMuted()) { player.unMute(); return false; }
                  player.mute();
                  return true;
                },
                seek: function (ratio) {
                  var d = player.getDuration() || 0;
                  player.seekTo(ratio * d, true);
                },
                seekOffset: function (seconds) {
                  var d = player.getDuration() || 0;
                  var c = player.getCurrentTime() || 0;
                  player.seekTo(Math.max(0, Math.min(d, c + seconds)), true);
                },
                setSpeed: function (rate) {
                  player.setPlaybackRate(rate);
                },
                destroy: function () {
                  if (poll) clearInterval(poll);
                  if (hardenTimer) clearInterval(hardenTimer);
                  try { player.destroy(); } catch (e) {}
                  host.remove();
                  blocker.remove();
                },
              });
            },
            onStateChange: function (event) {
              harden();
              if (event.data === YT.PlayerState.BUFFERING) ui.controls.setBuffering(true);
              if (event.data === YT.PlayerState.PLAYING) {
                ui.controls.setPlaying(true);
                ui.controls.setBuffering(false);
              }
              if (event.data === YT.PlayerState.PAUSED || event.data === YT.PlayerState.ENDED || event.data === YT.PlayerState.CUED) {
                ui.controls.setPlaying(false);
                ui.controls.setBuffering(false);
              }
            },
            onError: function () {
              reject(new Error('تعذّر تشغيل فيديو يوتيوب داخل المنصة'));
            },
          },
        });
      });
    });
  }

  function engineDrive(root, opts, ui, embedUrl) {
    if (opts.context === 'browser' && (opts.openUrl || embedUrl)) {
      return engineExternal(root, opts, ui, opts.openUrl || embedUrl);
    }
    var iframe = document.createElement('iframe');
    iframe.src = embedUrl;
    iframe.referrerPolicy = 'strict-origin-when-cross-origin';
    iframe.setAttribute('allow', 'autoplay; encrypted-media; fullscreen');
    iframe.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-presentation allow-forms');
    opts.stage.appendChild(iframe);

    ['smp-shield-top', 'smp-shield-tr', 'smp-shield-br'].forEach(function (cls) {
      var s = document.createElement('div');
      s.className = 'smp-shield ' + cls;
      opts.stage.appendChild(s);
    });

    ui.controls.destroy();
    var fsOnly = document.createElement('div');
    fsOnly.className = 'smp-controls';
    fsOnly.innerHTML = '<div style="flex:1"></div><button type="button" data-act="fs" title="ملء الشاشة داخل المنصة">⛶</button>';
    root.appendChild(fsOnly);
    fsOnly.querySelector('[data-act="fs"]').addEventListener('click', function () { ui.fullscreen.toggle(); });

    iframe.addEventListener('load', function () { ui.loader.finish(); });
    setTimeout(function () { ui.loader.finish(); }, 1800);

    return Promise.resolve({
      togglePlay: function () {},
      toggleMute: function () { return false; },
      seek: function () {},
      destroy: function () {
        iframe.remove();
        fsOnly.remove();
      },
    });
  }

  function engineExternal(root, opts, ui, openUrl) {
    ui.loader.finish();
    ui.controls.destroy();
    var inTelegram = !!(window.Telegram && window.Telegram.WebApp);
    var privateBrowser = opts.context === 'browser' || inTelegram;
    var box = document.createElement('div');
    box.className = 'smp-external';
    box.innerHTML = '<p>هذا الرابط يُفتح بعد التحقق من صلاحيتك.</p><button type="button">فتح الرابط الآمن</button>';
    root.appendChild(box);
    function go() {
      if (!openUrl) return;
      try {
        if (privateBrowser) {
          window.location.assign(openUrl);
          return;
        }
        var popup = window.open(openUrl, '_blank', 'noopener,noreferrer');
        if (!popup) window.location.assign(openUrl);
      } catch (e) {
        window.location.assign(openUrl);
      }
    }
    box.querySelector('button').addEventListener('click', go);
    if (privateBrowser) go();
    return Promise.resolve({
      togglePlay: function () {},
      toggleMute: function () { return false; },
      seek: function () {},
      destroy: function () { box.remove(); },
    });
  }

  /**
   * @param {Object} opts
   * @param {HTMLElement} opts.container
   * @param {string} opts.resourceId encrypted route key
   * @param {string} [opts.kind] mp4|youtube|drive|external — if omitted, resolve API is called
   * @param {string} [opts.resolveUrl]
   * @param {string} [opts.startUrl] required for mp4/hls
   * @param {string} [opts.youtubeId]
   * @param {string} [opts.embedUrl]
   * @param {string} [opts.openUrl]
   * @param {string} opts.studentName
   * @param {string} [opts.studentPhotoUrl]
   * @param {string} opts.csrfToken
   * @param {function(string):void} [opts.onError]
   */
  function mountSecureMediaPlayer(opts) {
    ensureStyles();
    var container = opts.container;
    container.innerHTML = '';
    container.style.position = container.style.position || 'relative';

    var root = document.createElement('div');
    root.className = 'smp-root';
    container.appendChild(root);

    var stage = document.createElement('div');
    stage.className = 'smp-stage';
    root.appendChild(stage);

    var cleanup = [];
    var engineApi = null;
    var destroyed = false;
    document.body.classList.add('fma-player-open');
    cleanup.push(function () { document.body.classList.remove('fma-player-open'); });

    var loader = mountLoading(root);
    var pendingPlay = false;
    var bootWatch = setTimeout(function () {
      if (engineApi) loader.finish();
    }, 12000);
    cleanup.push(function () { clearTimeout(bootWatch); });
    var fullscreen = bindStageFullscreen(root);

    function playFromUserTap() {
      var video = root.querySelector('video');
      if (engineApi && engineApi.togglePlay) {
        pendingPlay = false;
        engineApi.togglePlay();
        return;
      }
      pendingPlay = true;
      if (video) {
        if (isVideoPlaying(video)) {
          pendingPlay = false;
          video.pause();
          return;
        }
        requestMediaPlay(video);
      }
    }

    var controls = mountControls(root, {
      togglePlay: playFromUserTap,
      toggleMute: function () { return engineApi ? engineApi.toggleMute() : false; },
      seek: function (ratio) { if (engineApi) engineApi.seek(ratio); },
      seekOffset: function (seconds) { if (engineApi && engineApi.seekOffset) engineApi.seekOffset(seconds); },
      setSpeed: function (rate) { if (engineApi && engineApi.setSpeed) engineApi.setSpeed(rate); },
      toggleFullscreen: function () { fullscreen.toggle(); },
    });

    cleanup.push(applyPageDeterrents(root));
    if (global.mountSecureWatermark) {
      cleanup.push(global.mountSecureWatermark(root, opts.studentName, opts.studentPhotoUrl, { className: 'video-watermark-overlay' }));
    }
    cleanup.push(function () { controls.destroy(); });
    cleanup.push(function () { fullscreen.destroy(); });
    cleanup.push(function () { loader.destroy(); });

    var ui = { loader: loader, controls: controls, fullscreen: fullscreen };
    var localOpts = Object.assign({}, opts, { stage: stage });

    function accountSaveBookmark() {
      var shelf = global.StudentHlsShelf;
      if (!shelf) {
        controls.showToast('تعذّر الحفظ على هذا المتصفح');
        return;
      }
      if (shelf.has(opts.resourceId)) {
        shelf.forget(opts.resourceId);
        controls.setSaveState('idle');
        controls.showToast('أُزيلت المحاضرة من حسابك على هذا المتصفح');
        return;
      }
      controls.setSaveState('busy');
      Promise.resolve(shelf.bookmark({
        resourceId: opts.resourceId,
        title: opts.title || '',
        kind: 'youtube',
        quality: 'online',
      })).then(function () {
        controls.setSaveState('saved');
        controls.showToast('أُضيفت إلى التنزيلات — التشغيل من المنصة');
      }).catch(function (err) {
        controls.setSaveState('idle');
        controls.showToast((err && err.message) || 'تعذّر الحفظ');
      });
    }

    controls.enableSave({
      onSave: accountSaveBookmark,
      saved: !!(global.StudentHlsShelf && global.StudentHlsShelf.has(opts.resourceId)),
    });

    function fail(message) {
      loader.destroy();
      if (opts.onError) opts.onError(message || 'تعذّر تشغيل الوسائط');
    }

    function boot(payload) {
      var kind = payload.kind;
      loader.stage(0.2);
      var starter;
      if (kind === 'mp4' || kind === 'hls') {
        if (!opts.startUrl) throw new Error('مسار تشغيل الفيديو غير متوفر');
        starter = engineMp4(root, localOpts, ui);
      } else if (kind === 'youtube') {
        starter = engineYoutube(root, localOpts, ui, payload.youtube_id || opts.youtubeId);
      } else if (kind === 'drive') {
        starter = engineDrive(root, localOpts, ui, payload.embed_url || opts.embedUrl);
      } else if (kind === 'external') {
        starter = engineExternal(root, localOpts, ui, payload.open_url || opts.openUrl);
      } else {
        throw new Error('نوع الوسائط غير مدعوم');
      }

      return Promise.resolve(starter).then(function (api) {
        if (destroyed) {
          if (api && api.destroy) api.destroy();
          return;
        }
        engineApi = api;
        cleanup.push(function () { if (api && api.destroy) api.destroy(); });
        if (pendingPlay && api && api.togglePlay) {
          pendingPlay = false;
          api.togglePlay();
        }
      });
    }

    Promise.resolve()
      .then(function () {
        if (opts.kind) {
          return {
            kind: opts.kind,
            youtube_id: opts.youtubeId,
            embed_url: opts.embedUrl,
            open_url: opts.openUrl,
          };
        }
        if (!opts.resolveUrl) throw new Error('تعذّر تحديد نوع الوسائط');
        return fetch(opts.resolveUrl, {
          credentials: 'same-origin',
          headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': opts.csrfToken },
        }).then(function (res) {
          if (!res.ok) return failure(res, 'غير مصرح بتشغيل هذا المحتوى');
          return res.json();
        });
      })
      .then(boot)
      .catch(function (err) {
        if (!destroyed) fail(err.message || 'حدث خطأ أثناء التشغيل');
      });

    return function destroy() {
      destroyed = true;
      cleanup.slice().reverse().forEach(function (fn) {
        try { fn(); } catch (e) {}
      });
      container.innerHTML = '';
    };
  }

  function mountSecureVideoPlayer(legacyOpts) {
    return mountSecureMediaPlayer({
      container: legacyOpts.container,
      resourceId: legacyOpts.resourceId,
      kind: 'mp4',
      startUrl: legacyOpts.startUrl,
      studentName: legacyOpts.studentName,
      studentPhotoUrl: legacyOpts.studentPhotoUrl,
      csrfToken: legacyOpts.csrfToken,
      onError: legacyOpts.onError,
    });
  }

  global.mountSecureMediaPlayer = mountSecureMediaPlayer;
  global.mountSecureVideoPlayer = mountSecureVideoPlayer;
})(window);
