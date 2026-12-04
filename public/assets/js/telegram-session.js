(function (window, document) {
  var meta = document.querySelector('meta[name="telegram-session-ping"]');
  if (!meta || !meta.content) return;

  function payload() {
    var initData = '';
    var platform = '';
    try {
      if (window.Telegram && Telegram.WebApp) {
        Telegram.WebApp.ready();
        initData = Telegram.WebApp.initData || '';
        platform = Telegram.WebApp.platform || '';
      }
    } catch (e) { /* host without WebApp */ }

    return { init_data: initData, platform: platform };
  }

  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  fetch(meta.content, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': csrf,
    },
    body: JSON.stringify(payload()),
  }).catch(function () {});
})(window, document);
