/**
 * Side drawer of lectures saved on this browser + a shared save-progress HUD.
 */
(function (global, document) {
  'use strict';

  var drawer = document.getElementById('fmaSavedDrawer');
  var scrim = document.getElementById('fmaSavedScrim');
  var listEl = drawer ? drawer.querySelector('[data-saved-list]') : null;
  var emptyEl = drawer ? drawer.querySelector('[data-saved-empty]') : null;
  var resourcesUrl = drawer ? drawer.getAttribute('data-resources-url') : '';
  var hudTimer = null;

  function shelf() {
    return global.StudentHlsShelf;
  }

  function open() {
    if (!drawer) return;
    paint();
    drawer.classList.add('is-open');
    if (scrim) scrim.classList.add('is-on');
    drawer.setAttribute('aria-hidden', 'false');
  }

  function close() {
    if (!drawer) return;
    drawer.classList.remove('is-open');
    if (scrim) scrim.classList.remove('is-on');
    drawer.setAttribute('aria-hidden', 'true');
  }

  function toggle() {
    if (drawer && drawer.classList.contains('is-open')) close();
    else open();
  }

  function paintCounts(n) {
    var fab = document.getElementById('fmaSavedFab');
    if (fab) fab.setAttribute('data-count', String(n));
    document.querySelectorAll('[data-saved-count]').forEach(function (el) {
      el.textContent = String(n);
      el.classList.toggle('is-on', n > 0);
    });
  }

  function itemHtml(row, api) {
    return '<article class="fma-saved-item">' +
      '<button type="button" class="fma-saved-play" data-play="' + encodeURIComponent(row.id) + '" title="تشغيل">' +
        '<i class="bi bi-play-fill"></i></button>' +
      '<div class="fma-saved-copy"><strong></strong><small>' + api.qualityLabel(row.quality) + '</small></div>' +
      '<button type="button" class="fma-saved-del" data-del="' + encodeURIComponent(row.id) + '" title="حذف من الحساب">' +
        '<i class="bi bi-trash3"></i></button></article>';
  }

  function fillList(host, rows, api) {
    if (!host) return;
    host.innerHTML = rows.map(function (row) { return itemHtml(row, api); }).join('');
    host.querySelectorAll('.fma-saved-item').forEach(function (el, i) {
      var title = el.querySelector('strong');
      if (title) title.textContent = rows[i].title || 'محاضرة';
    });
  }

  function paint() {
    var api = shelf();
    var rows = api && api.list ? api.list() : [];
    paintCounts(rows.length);
    var railList = document.querySelector('[data-saved-rail-list]');
    var railEmpty = document.querySelector('[data-saved-rail-empty]');
    if (railEmpty) railEmpty.hidden = rows.length > 0;
    if (!rows.length) {
      if (listEl) listEl.innerHTML = '';
      if (emptyEl) emptyEl.hidden = false;
      if (railList) railList.innerHTML = '';
      return;
    }
    if (emptyEl) emptyEl.hidden = true;
    fillList(listEl, rows, api);
    fillList(railList, rows, api);
  }

  function play(id) {
    var api = shelf();
    var row = api && api.get ? api.get(id) : { id: id, title: '' };
    close();
    if (typeof global.openProtectedMedia === 'function') {
      global.openProtectedMedia(row.id, row.title || '');
      return;
    }
    if (resourcesUrl) {
      global.location.href = resourcesUrl + (resourcesUrl.indexOf('?') === -1 ? '?' : '&') + 'play=' + encodeURIComponent(id);
    }
  }

  function ensureHud() {
    var el = document.getElementById('fmaSaveHud');
    if (el) return el;
    el = document.createElement('div');
    el.id = 'fmaSaveHud';
    el.className = 'fma-save-hud';
    el.innerHTML =
      '<div class="fma-save-ring" data-ring><span data-pct>0%</span></div>' +
      '<div class="fma-save-copy"><strong data-title></strong><small data-sub></small>' +
      '<div class="fma-save-track"><i data-bar></i></div></div>';
    document.body.appendChild(el);
    return el;
  }

  function showHud(detail) {
    var el = ensureHud();
    var phase = detail.phase || 'progress';
    var total = Math.max(1, Number(detail.total) || 1);
    var done = Math.max(0, Number(detail.done) || 0);
    var pct = phase === 'done' ? 100 : Math.min(100, Math.round((done / total) * 100));
    el.classList.add('is-on');
    el.classList.toggle('is-done', phase === 'done');
    el.querySelector('[data-title]').textContent = detail.title || 'حفظ المحاضرة';
    el.querySelector('[data-pct]').textContent = pct + '%';
    el.querySelector('[data-ring]').style.setProperty('--p', String(pct));
    el.querySelector('[data-bar]').style.width = pct + '%';
    if (phase === 'error') {
      el.querySelector('[data-sub]').textContent = detail.message || 'تعذّر الحفظ';
    } else if (phase === 'done') {
      el.querySelector('[data-sub]').textContent = 'جاهزة في قائمتك الجانبية';
    } else if (phase === 'start') {
      el.querySelector('[data-sub]').textContent = 'تجهيز الحفظ داخل الحساب…';
    } else {
      el.querySelector('[data-sub]').textContent = 'حفظ المقاطع ' + done + ' / ' + total;
    }
    if (hudTimer) clearTimeout(hudTimer);
    if (phase === 'done' || phase === 'error') {
      hudTimer = setTimeout(function () { el.classList.remove('is-on', 'is-done'); }, 3200);
    }
  }

  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-open-saved-lectures], #fmaSavedFab')) {
      e.preventDefault();
      toggle();
      return;
    }
    if (e.target.closest('[data-close-saved-lectures]') || e.target === scrim) {
      close();
      return;
    }
    var playBtn = e.target.closest('[data-play]');
    if (playBtn && (drawer && drawer.contains(playBtn) || playBtn.closest('[data-saved-rail-list]'))) {
      play(decodeURIComponent(playBtn.getAttribute('data-play')));
      return;
    }
    var delBtn = e.target.closest('[data-del]');
    if (delBtn && shelf() && (drawer && drawer.contains(delBtn) || delBtn.closest('[data-saved-rail-list]'))) {
      shelf().forget(decodeURIComponent(delBtn.getAttribute('data-del')));
    }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') close();
  });
  document.addEventListener('fma-hls-shelf-changed', paint);
  document.addEventListener('fma-hls-shelf-progress', function (e) {
    showHud(e.detail || {});
  });

  paint();

  global.StudentSavedDrawer = { open: open, close: close, toggle: toggle, paint: paint };
})(window, document);
