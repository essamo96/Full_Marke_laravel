/**
 * Store encrypted HLS segments in this browser's Cache Storage so a paid
 * student can re-watch from the portal on a weak connection. The AES key is
 * never stored; playback still needs a live session. Nothing is written to
 * Downloads / the photo gallery.
 */
(function (global) {
  'use strict';

  var CACHE = 'fma-hls-shelf-v1';
  var META_KEY = 'fmaHlsShelf';
  var jobs = {};
  var cachePromise = null;

  function stableUrl(url) {
    try {
      var u = new URL(url, location.href);
      return u.origin + u.pathname;
    } catch (e) {
      return String(url || '').split('?')[0];
    }
  }

  function isSegment(url) {
    return /\.ts$/i.test(stableUrl(url));
  }

  function isKey(url) {
    return /\/hls\/key$/i.test(stableUrl(url));
  }

  function isPlaylist(url) {
    return /\.m3u8$/i.test(stableUrl(url));
  }

  function readMeta() {
    try {
      var raw = localStorage.getItem(META_KEY);
      var list = raw ? JSON.parse(raw) : [];
      return Array.isArray(list) ? list : [];
    } catch (e) {
      return [];
    }
  }

  function writeMeta(list) {
    try { localStorage.setItem(META_KEY, JSON.stringify(list)); } catch (e) {}
    try {
      document.dispatchEvent(new CustomEvent('fma-hls-shelf-changed'));
    } catch (e) {}
  }

  function emitProgress(detail) {
    try {
      document.dispatchEvent(new CustomEvent('fma-hls-shelf-progress', { detail: detail || {} }));
    } catch (e) {}
  }

  function find(id) {
    var sid = String(id || '');
    var list = readMeta();
    for (var i = 0; i < list.length; i++) {
      if (String(list[i].id) === sid) return list[i];
    }
    return null;
  }

  // Quality of a fully stored copy ('saver' | 'low' | 'high'), or null for bookmarks / nothing saved.
  function savedQuality(id) {
    var row = find(id);
    if (!row || !(row.segments > 0)) return null;
    if (row.quality === 'high' || row.quality === 'low' || row.quality === 'saver') return row.quality;
    return null;
  }

  function upsert(entry) {
    var list = readMeta().filter(function (row) { return String(row.id) !== String(entry.id); });
    list.unshift(entry);
    writeMeta(list);
  }

  function removeMeta(id) {
    writeMeta(readMeta().filter(function (row) { return String(row.id) !== String(id); }));
  }

  function qualityLabel(q) {
    if (q === 'high') return 'جودة عالية';
    if (q === 'saver') return 'إنترنت ضعيف 360p';
    if (q === 'low') return 'توفير البيانات';
    return 'من المنصة';
  }

  function bookmark(opts) {
    var id = String(opts.resourceId || '');
    if (!id) return Promise.reject(new Error('المحاضرة غير معروفة'));
    upsert({
      id: id,
      title: opts.title || 'محاضرة',
      quality: opts.quality || 'online',
      kind: opts.kind || 'link',
      segments: 0,
      bytes: 0,
      savedAt: Date.now()
    });
    emitProgress({ phase: 'start', id: id, title: opts.title || 'محاضرة', done: 0, total: 1, quality: 'online' });
    emitProgress({ phase: 'progress', id: id, title: opts.title || 'محاضرة', done: 1, total: 1, quality: 'online' });
    emitProgress({ phase: 'done', id: id, title: opts.title || 'محاضرة', done: 1, total: 1, quality: 'online' });
    return Promise.resolve(find(id));
  }

  // Opened once and reused: every segment of a saved lecture goes through here.
  function openCache() {
    if (!global.caches) return Promise.reject(new Error('هذا المتصفح لا يدعم الحفظ داخل المنصة'));
    if (!cachePromise) {
      cachePromise = caches.open(CACHE).catch(function (err) {
        cachePromise = null;
        throw err;
      });
    }
    return cachePromise;
  }

  function emptyStats(bytes, startedAt) {
    var now = performance && performance.now ? performance.now() : Date.now();
    var start = typeof startedAt === 'number' ? startedAt : now;
    return {
      aborted: false,
      loaded: bytes || 0,
      retry: 0,
      total: bytes || 0,
      chunkCount: 1,
      bwEstimate: 0,
      loading: { start: start, first: start, end: Math.max(now, start + 1) },
      parsing: { start: 0, end: 0 },
      buffering: { start: 0, first: 0, end: 0 }
    };
  }

  function playlistUrls(text, base) {
    var out = [];
    String(text || '').split(/\r?\n/).forEach(function (line) {
      line = line.trim();
      if (!line || line.charAt(0) === '#') return;
      try { out.push(new URL(line, base).href); } catch (e) {}
    });
    return out;
  }

  function pickVariant(master, quality, base) {
    var lines = String(master || '').split(/\r?\n/);
    var urls = [];
    var i;
    for (i = 0; i < lines.length; i++) {
      if (/EXT-X-STREAM-INF/i.test(lines[i]) && lines[i + 1]) {
        urls.push(lines[++i].trim());
      }
    }
    if (!urls.length) return null;
    var chosen = quality === 'high' ? urls[urls.length - 1] : urls[0];
    urls.forEach(function (u) {
      if (quality === 'high' && /\/high\//.test(u)) chosen = u;
      if (quality === 'low' && /\/low\//.test(u)) chosen = u;
      if (quality === 'saver' && /\/saver\//.test(u)) chosen = u;
    });
    try { return new URL(chosen, base).href; } catch (e) { return chosen; }
  }

  function fetchWithRetry(url, token, maxAttempts) {
    var attempt = 0;
    function step() {
      if (token && token.aborted) return Promise.reject(new Error('أُلغي الحفظ'));
      attempt++;
      return fetch(url, { credentials: 'same-origin' }).then(function (res) {
        if (res.ok) return res;
        if (res.status === 403 || res.status === 404 || attempt >= maxAttempts) {
          throw new Error('تعذّر حفظ أحد المقاطع');
        }
        return new Promise(function (r) { setTimeout(r, 1000 * attempt); }).then(step);
      }, function () {
        if (attempt >= maxAttempts) throw new Error('تعذّر حفظ أحد المقاطع — تحقّق من الاتصال وأعد المحاولة');
        return new Promise(function (r) { setTimeout(r, 1200 * attempt); }).then(step);
      });
    }
    return step();
  }

  function fetchText(url) {
    return fetch(url, { credentials: 'same-origin' }).then(function (res) {
      if (!res.ok) throw new Error('تعذّر قراءة قائمة البث');
      return res.text();
    });
  }

  function runQueue(items, limit, worker) {
    var i = 0;
    var active = 0;
    return new Promise(function (resolve, reject) {
      function pump() {
        if (i >= items.length && active === 0) {
          resolve();
          return;
        }
        while (active < limit && i < items.length) {
          (function (item, index) {
            active++;
            Promise.resolve(worker(item, index)).then(function () {
              active--;
              pump();
            }, function (err) {
              reject(err);
            });
          }(items[i], i));
          i++;
        }
      }
      pump();
    });
  }

  /**
   * Always-on play cache for authenticated HLS: every .ts watched is stored in
   * Cache Storage (path only, no ?st=) so seeks / rebuffers reuse local bytes.
   * AES keys and playlists never enter the cache. Requires a live login session
   * to decrypt — this is not an offline file export.
   */
  function createLoader(Hls, resourceId) {
    var Base = Hls.DefaultConfig.loader;
    function ShelfLoader(config) {
      Base.call(this, config);
    }
    ShelfLoader.prototype = Object.create(Base.prototype);
    ShelfLoader.prototype.constructor = ShelfLoader;
    ShelfLoader.prototype.load = function (context, config, callbacks) {
      var self = this;
      var url = context && context.url ? context.url : '';
      if (!url || isKey(url) || isPlaylist(url) || !isSegment(url) || !global.caches) {
        return Base.prototype.load.call(this, context, config, callbacks);
      }
      var key = stableUrl(url);
      var startedAt = performance && performance.now ? performance.now() : Date.now();
      var delivered = false;
      var cacheBox = null;
      var pendingPut = null;
      var originalSuccess = callbacks.onSuccess;
      var originalError = callbacks.onError;

      function remember(cache, data) {
        try {
          var copy = data.slice ? data.slice(0) : data;
          cache.put(key, new Response(copy, {
            status: 200,
            headers: { 'Content-Type': 'video/mp2t' }
          }));
        } catch (e) {}
      }

      // Network starts immediately. Waiting for Cache Storage first made every
      // segment late, so a fast connection still underran and showed the spinner.
      callbacks.onSuccess = function (response, stats, ctx, xhr) {
        if (delivered) return;
        delivered = true;
        if (response && response.data) {
          if (cacheBox) remember(cacheBox, response.data);
          else pendingPut = function (cache) { remember(cache, response.data); };
        }
        originalSuccess(response, stats, ctx, xhr);
      };
      callbacks.onError = function (error, ctx, xhr, stats) {
        if (delivered) return;
        if (originalError) originalError(error, ctx, xhr, stats);
      };
      Base.prototype.load.call(self, context, config, callbacks);

      openCache().then(function (cache) {
        cacheBox = cache;
        if (pendingPut) pendingPut(cache);
        return cache.match(key).then(function (hit) {
          if (!hit || delivered) return null;
          return hit.arrayBuffer().then(function (data) {
            if (delivered) return;
            delivered = true;
            try { self.abort(); } catch (e) {}
            originalSuccess({ url: url, data: data }, emptyStats(data.byteLength, startedAt), context, null);
          });
        });
      }).catch(function () { /* network request already running */ });
    };
    return ShelfLoader;
  }

  function save(opts) {
    var id = String(opts.resourceId || '');
    var quality = (opts.quality === 'high' || opts.quality === 'saver') ? opts.quality : 'low';
    if (!id) return Promise.reject(new Error('المحاضرة غير معروفة'));
    if (jobs[id]) return Promise.reject(new Error('جاري حفظ هذه المحاضرة بالفعل'));

    var token = { aborted: false };
    jobs[id] = token;

    function progress(done, total) {
      emitProgress({
        phase: 'progress',
        id: id,
        title: opts.title || 'محاضرة',
        done: done,
        total: total,
        quality: quality,
      });
      if (opts.onProgress) opts.onProgress(done, total, quality);
    }

    emitProgress({ phase: 'start', id: id, title: opts.title || 'محاضرة', done: 0, total: 1, quality: quality });

    return Promise.resolve()
      .then(function () {
        if (!opts.session || opts.session.kind !== 'hls' || !opts.session.master_url) {
          throw new Error('الحفظ يحتاج اكتمال تحويل الجودة أولاً');
        }
        progress(0, 1);
        return fetchText(opts.session.master_url);
      })
      .then(function (master) {
        var variant = pickVariant(master, quality, opts.session.master_url);
        if (!variant) throw new Error('تعذّر اختيار الجودة المطلوبة');
        return fetchText(variant).then(function (index) {
          return playlistUrls(index, variant).filter(isSegment);
        });
      })
      .then(function (segments) {
        if (!segments.length) throw new Error('لا توجد مقاطع لحفظها');
        return openCache().then(function (cache) {
          var bytes = 0;
          var finished = 0;
          return runQueue(segments, 2, function (url) {
            if (token.aborted) throw new Error('أُلغي الحفظ');
            var key = stableUrl(url);
            // Resume-friendly: skip segments already stored from an earlier interrupted attempt.
            return cache.match(key).then(function (existing) {
              if (existing) {
                bytes += Number(existing.headers.get('Content-Length') || 0);
                finished++;
                progress(finished, segments.length);
                return;
              }
              return fetchWithRetry(url, token, 3).then(function (res) {
                bytes += Number(res.headers.get('Content-Length') || 0);
                return cache.put(key, res);
              }).then(function () {
                finished++;
                progress(finished, segments.length);
              });
            });
          }).then(function () {
            upsert({
              id: id,
              title: opts.title || 'محاضرة',
              quality: quality,
              segments: segments.length,
              bytes: bytes,
              savedAt: Date.now()
            });
            return find(id);
          });
        });
      })
      .then(function (row) {
        delete jobs[id];
        emitProgress({ phase: 'done', id: id, title: opts.title || 'محاضرة', done: 1, total: 1, quality: quality });
        return row;
      }, function (err) {
        delete jobs[id];
        emitProgress({ phase: 'error', id: id, title: opts.title || 'محاضرة', message: err && err.message });
        throw err;
      });
  }

  function forget(id) {
    removeMeta(id);
    if (!global.caches) return Promise.resolve();
    return openCache().then(function (cache) {
      return cache.keys().then(function (keys) {
        return Promise.all(keys.map(function (req) {
          var path = stableUrl(req.url);
          if (path.indexOf('/videos/' + encodeURIComponent(id) + '/') !== -1 ||
              path.indexOf('/videos/' + id + '/') !== -1) {
            return cache.delete(req);
          }
          return null;
        }));
      });
    }).catch(function () {});
  }

  function abort(id) {
    if (jobs[id]) jobs[id].aborted = true;
  }

  function mountPanel(root, opts) {
    if (!root) return;
    opts = opts || {};

    function paint() {
      var list = readMeta();
      var host = root.querySelector('[data-shelf-list]') || root;
      if (!list.length) {
        root.classList.add('d-none');
        host.innerHTML = '';
        return;
      }
      root.classList.remove('d-none');
      host.innerHTML = list.map(function (row) {
        return '<div class="saved-lecture-chip">' +
          '<button type="button" class="saved-lecture-play" data-play="' + encodeURIComponent(row.id) + '">' +
            '<i class="bi bi-play-fill"></i> ' +
            '<span class="saved-lecture-title"></span>' +
            '<small>' + qualityLabel(row.quality) + '</small>' +
          '</button>' +
          '<button type="button" class="saved-lecture-del" data-del="' + encodeURIComponent(row.id) + '" title="إزالة من الحساب">×</button>' +
        '</div>';
      }).join('');
      host.querySelectorAll('.saved-lecture-chip').forEach(function (el, i) {
        var title = el.querySelector('.saved-lecture-title');
        if (title) title.textContent = list[i].title;
      });
    }

    root.addEventListener('click', function (e) {
      var play = e.target.closest('[data-play]');
      if (play && opts.onPlay) {
        var id = decodeURIComponent(play.getAttribute('data-play'));
        var row = find(id);
        if (row) opts.onPlay(row);
        return;
      }
      var del = e.target.closest('[data-del]');
      if (del) {
        forget(decodeURIComponent(del.getAttribute('data-del')));
      }
    });
    document.addEventListener('fma-hls-shelf-changed', paint);
    paint();
  }

  global.StudentHlsShelf = {
    has: function (id) { return !!find(id); },
    get: find,
    savedQuality: savedQuality,
    list: readMeta,
    qualityLabel: qualityLabel,
    loader: createLoader,
    save: save,
    bookmark: bookmark,
    forget: forget,
    abort: abort,
    mountPanel: mountPanel
  };
})(window);
