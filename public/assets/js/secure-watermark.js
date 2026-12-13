/**
 * Single canonical watermark (student name + photo) for video, PDF, and image.
 * It stays small and faint, rests on the frame edges, and glides slowly
 * between adjacent corners so a leak still identifies the student without
 * pulling the eye across the lesson.
 */
(function (global) {
  'use strict';

  var DWELL_MS = 16000;
  var GLIDE_MS = 7000;
  var CYCLE_MS = DWELL_MS + GLIDE_MS;
  var OPACITY = 0.32;

  // Edge anchors only — never the centre, and never the control bar.
  var ANCHORS = [
    { x: 0.07, y: 0.10, align: 'left' },
    { x: 0.93, y: 0.10, align: 'right' },
    { x: 0.93, y: 0.70, align: 'right' },
    { x: 0.07, y: 0.70, align: 'left' }
  ];

  function hashName(name) {
    var h = 0;
    var s = String(name || '');
    for (var i = 0; i < s.length; i++) {
      h = ((h << 5) - h) + s.charCodeAt(i);
      h |= 0;
    }
    return Math.abs(h);
  }

  function smoothstep(t) {
    if (t <= 0) return 0;
    if (t >= 1) return 1;
    return t * t * (3 - 2 * t);
  }

  function lerp(a, b, t) {
    return a + (b - a) * t;
  }

  function mountSecureWatermark(container, studentName, studentPhotoUrl, opts) {
    opts = opts || {};
    var className = opts.className || 'secure-watermark-overlay';
    var name = String(studentName || '').trim() || 'طالب';

    var canvas = document.createElement('canvas');
    canvas.className = className;
    canvas.style.position = 'absolute';
    canvas.style.inset = '0';
    canvas.style.width = '100%';
    canvas.style.height = '100%';
    canvas.style.pointerEvents = 'none';
    canvas.style.zIndex = '9999';
    container.appendChild(canvas);

    var ctx = canvas.getContext('2d');
    var raf = null;
    var wakeTimer = null;
    var lastFrameAt = 0;
    var photo = null;
    var startedAt = Date.now() - (hashName(name) % (CYCLE_MS * ANCHORS.length));
    var pausedAt = 0;
    var destroyed = false;

    if (studentPhotoUrl) {
      photo = new Image();
      photo.crossOrigin = 'anonymous';
      photo.onload = function () { if (!destroyed && !document.hidden) renderOnce(); };
      photo.src = studentPhotoUrl;
    }

    function resize() {
      var rect = container.getBoundingClientRect();
      canvas.width = rect.width;
      canvas.height = rect.height;
      if (!destroyed && !document.hidden) renderOnce();
    }

    function currentPose() {
      var elapsed = Math.max(0, Date.now() - startedAt);
      var index = Math.floor(elapsed / CYCLE_MS) % ANCHORS.length;
      var next = (index + 1) % ANCHORS.length;
      var local = elapsed % CYCLE_MS;
      var from = ANCHORS[index];
      var to = ANCHORS[next];
      var t = local < DWELL_MS ? 0 : smoothstep((local - DWELL_MS) / GLIDE_MS);

      return {
        x: lerp(from.x, to.x, t),
        y: lerp(from.y, to.y, t),
        align: t < 0.5 ? from.align : to.align,
        dwelling: local < DWELL_MS,
        dwellRemaining: local < DWELL_MS ? (DWELL_MS - local) : 0
      };
    }

    function drawChip(width, height, pose) {
      var fontSize = Math.min(16, Math.max(11, Math.round(height * 0.022)));
      var photoSize = Math.min(22, Math.max(16, Math.round(height * 0.028)));
      var gap = 6;
      var x = width * pose.x;
      var y = height * pose.y;
      var hasPhoto = photo && photo.complete && photo.naturalWidth;
      var alignRight = pose.align === 'right';

      ctx.globalAlpha = OPACITY;
      ctx.font = '500 ' + fontSize + 'px "Segoe UI", Tahoma, sans-serif';
      ctx.textAlign = alignRight ? 'right' : 'left';
      ctx.textBaseline = 'middle';
      ctx.lineWidth = Math.max(1, fontSize * 0.1);
      ctx.strokeStyle = 'rgba(0,0,0,0.45)';
      ctx.fillStyle = '#ffffff';
      ctx.shadowColor = 'rgba(0,0,0,0.35)';
      ctx.shadowBlur = 2;

      var textX = x;
      if (hasPhoto) {
        var photoX = alignRight ? x - photoSize / 2 : x + photoSize / 2;
        textX = alignRight ? x - photoSize - gap : x + photoSize + gap;
        ctx.save();
        ctx.beginPath();
        ctx.arc(photoX, y, photoSize / 2, 0, Math.PI * 2);
        ctx.clip();
        ctx.drawImage(photo, photoX - photoSize / 2, y - photoSize / 2, photoSize, photoSize);
        ctx.restore();
      }

      ctx.strokeText(name, textX, y);
      ctx.fillText(name, textX, y);
    }

    function clearSchedule() {
      if (raf) { cancelAnimationFrame(raf); raf = null; }
      if (wakeTimer) { clearTimeout(wakeTimer); wakeTimer = null; }
    }

    function renderOnce() {
      var width = canvas.width;
      var height = canvas.height;
      var pose = currentPose();
      if (width && height) {
        ctx.clearRect(0, 0, width, height);
        drawChip(width, height, pose);
      }
      return pose;
    }

    function tick(now) {
      raf = null;
      if (destroyed || document.hidden) return;
      // Throttle glide repaints to ~24fps to avoid GPU jank on low-end mobile devices.
      if (now && lastFrameAt && (now - lastFrameAt) < 40) {
        raf = requestAnimationFrame(tick);
        return;
      }
      lastFrameAt = now || 0;
      var pose = renderOnce();
      if (pose.dwelling) {
        // Stationary for up to 16s: sleep instead of repainting 60 times/sec over video.
        wakeTimer = setTimeout(function () {
          wakeTimer = null;
          if (!destroyed && !document.hidden) raf = requestAnimationFrame(tick);
        }, Math.max(50, pose.dwellRemaining));
        return;
      }
      raf = requestAnimationFrame(tick);
    }

    function onVisibility() {
      if (document.hidden) {
        clearSchedule();
        pausedAt = Date.now();
        return;
      }
      if (pausedAt) {
        startedAt += Date.now() - pausedAt;
        pausedAt = 0;
      }
      if (!raf && !wakeTimer) tick(0);
    }

    var resizeObserver = new ResizeObserver(resize);
    resizeObserver.observe(container);
    document.addEventListener('visibilitychange', onVisibility);
    resize();
    tick(0);

    return function destroy() {
      destroyed = true;
      clearSchedule();
      document.removeEventListener('visibilitychange', onVisibility);
      resizeObserver.disconnect();
      canvas.remove();
    };
  }

  global.mountSecureWatermark = mountSecureWatermark;
})(window);
