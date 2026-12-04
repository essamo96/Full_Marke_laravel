(function (window, document) {
  var KEY = 'fma_tg_device_id';

  function canvasMark() {
    try {
      var c = document.createElement('canvas');
      c.width = 120;
      c.height = 20;
      var x = c.getContext('2d');
      if (!x) return 'nocanvas';
      x.textBaseline = 'top';
      x.font = '14px Arial';
      x.fillStyle = '#c00';
      x.fillRect(0, 0, 120, 20);
      x.fillStyle = '#111';
      x.fillText('FMA', 2, 2);
      return c.toDataURL().slice(-64);
    } catch (e) {
      return 'canvas-err';
    }
  }

  function buildId() {
    var parts = [
      navigator.userAgent || '',
      (screen.width || 0) + 'x' + (screen.height || 0) + 'x' + (screen.colorDepth || 0),
      Intl.DateTimeFormat().resolvedOptions().timeZone || '',
      navigator.platform || '',
      canvasMark(),
    ];
    var raw = parts.join('|');
    var out = '';
    for (var i = 0; i < raw.length; i++) out += raw.charCodeAt(i).toString(16);
    return out.slice(0, 128);
  }

  function deviceId() {
    try {
      var stored = localStorage.getItem(KEY);
      if (stored && stored.length >= 16) return stored;
      var id = buildId();
      localStorage.setItem(KEY, id);
      return id;
    } catch (e) {
      return buildId();
    }
  }

  var id = deviceId();
  window.__FMA_DEVICE_ID = id;

  var origFetch = window.fetch;
  if (typeof origFetch === 'function') {
    window.fetch = function (input, init) {
      init = init || {};
      var headers = new Headers(init.headers || {});
      if (!headers.has('X-Device-ID')) headers.set('X-Device-ID', id);
      init.credentials = init.credentials || 'same-origin';
      init.headers = headers;
      return origFetch.call(this, input, init);
    };
  }

  window.bindTelegramDevice = function (url) {
    if (!url) return Promise.resolve({ success: true });
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrf,
        'X-Device-ID': id,
      },
      body: JSON.stringify({ device_id: id }),
    }).then(function (res) {
      return res.json().then(function (body) {
        body = body || {};
        body.http = res.status;
        if (!res.ok) {
          var err = new Error(body.message || 'هذا الحساب مرتبط بجهاز آخر.');
          err.body = body;
          throw err;
        }
        return body;
      }, function () {
        if (!res.ok) throw new Error('هذا الحساب مرتبط بجهاز آخر.');
        return { success: true };
      });
    });
  };
})(window, document);
