/**
 * Resource library workspace - shrink a video in the browser before it is uploaded.
 *
 *   RL.VideoPrep.prepare(file, { onProgress(ratio, estimateBytes) })
 *     -> { promise: Promise<{ file, compressed, identifier, note }>, cancel() }
 *
 * The video is converted on this device (WebCodecs, through public/assets/vendor/mediabunny)
 * to H.264/AAC no taller than RL.config.upload.compress.max_height, with a key frame every
 * HLS segment so the server can stream-copy it instead of encoding it again. The result is
 * kept in the origin private file system, so picking the same file again after a reload or a
 * lost connection reuses it and the upload resumes where it stopped.
 *
 * Anything unexpected (no WebCodecs, odd codec, not enough space, conversion error) falls back
 * to uploading the original file: compression is a speed-up, never a requirement.
 */
(function (window, document) {
  'use strict';

  const RL = window.RL;
  const CACHE_DIR = 'rl-video-prep';
  const CACHE_DAYS = 3;
  let loading = null;

  function settings() {
    return (RL.config.upload && RL.config.upload.compress) || null;
  }

  function hash(text) {
    let a = 0x811c9dc5;
    let b = 0x9e3779b9 ^ text.length;
    for (let i = 0; i < text.length; i++) {
      const c = text.charCodeAt(i);
      a = Math.imul(a ^ c, 16777619);
      b = Math.imul(b ^ c, 2246822507);
    }
    return (a >>> 0).toString(16).padStart(8, '0') + (b >>> 0).toString(16).padStart(8, '0');
  }

  function signature(file) {
    return hash([file.name, file.size, file.lastModified || 0].join('|'));
  }

  /** Stable across reloads, at most 40 characters (the chunk receiver truncates longer ones). */
  function identifierFor(file, compressed, source) {
    return (compressed ? 'c' : 'o') + signature(source || file) + '-' + file.size;
  }

  function original(file, note) {
    return { file: file, compressed: false, identifier: identifierFor(file, false), note: note || null };
  }

  function supported() {
    const cfg = settings();
    return !!(cfg && cfg.script && window.VideoEncoder && window.VideoDecoder && window.AudioDecoder && window.isSecureContext);
  }

  function load() {
    if (window.Mediabunny) return Promise.resolve(window.Mediabunny);
    if (!loading) {
      loading = new Promise(function (resolve, reject) {
        const script = document.createElement('script');
        script.src = settings().script;
        script.async = true;
        script.onload = function () { window.Mediabunny ? resolve(window.Mediabunny) : reject(new Error('mediabunny missing')); };
        script.onerror = function () { loading = null; reject(new Error('mediabunny failed to load')); };
        document.head.appendChild(script);
      });
    }
    return loading;
  }

  function even(n) {
    return Math.max(2, Math.round(n / 2) * 2);
  }

  function outputName(name) {
    return String(name || 'video').replace(/\.[^/.]+$/, '') + '.mp4';
  }

  // ---------------------------------------------------------------- cache (OPFS)

  async function cacheDir() {
    if (!navigator.storage || !navigator.storage.getDirectory) return null;
    try {
      const root = await navigator.storage.getDirectory();
      return await root.getDirectoryHandle(CACHE_DIR, { create: true });
    } catch (e) {
      return null;
    }
  }

  async function readMeta(dir, key) {
    try {
      const handle = await dir.getFileHandle(key + '.json');
      return JSON.parse(await (await handle.getFile()).text());
    } catch (e) {
      return null;
    }
  }

  async function writeMeta(dir, key, meta) {
    const handle = await dir.getFileHandle(key + '.json', { create: true });
    const writable = await handle.createWritable();
    await writable.write(JSON.stringify(meta));
    await writable.close();
  }

  async function drop(dir, key) {
    for (const name of [key + '.json', key + '.mp4']) {
      try { await dir.removeEntry(name); } catch (e) { /* already gone */ }
    }
  }

  /** Converted files older than CACHE_DAYS, and half-written ones, are removed. */
  async function sweep(dir, keep) {
    const cutoff = Date.now() - CACHE_DAYS * 86400000;
    const keys = new Set();
    try {
      for await (const name of dir.keys()) keys.add(name.replace(/\.(json|mp4)$/, ''));
    } catch (e) {
      return;
    }
    for (const key of keys) {
      if (key === keep) continue;
      const meta = await readMeta(dir, key);
      if (!meta || !meta.done || meta.created < cutoff) await drop(dir, key);
    }
  }

  async function cached(dir, key, source) {
    const meta = await readMeta(dir, key);
    if (!meta || !meta.done) return null;
    try {
      const file = await (await dir.getFileHandle(key + '.mp4')).getFile();
      if (file.size !== meta.size) return null;
      return new File([file], outputName(source.name), { type: 'video/mp4', lastModified: source.lastModified });
    } catch (e) {
      return null;
    }
  }

  async function freeBytes() {
    try {
      const estimate = await navigator.storage.estimate();
      return Math.max(0, (estimate.quota || 0) - (estimate.usage || 0));
    } catch (e) {
      return 0;
    }
  }

  // ---------------------------------------------------------------- plan

  /** What to convert to, or a reason to upload the original as it is. */
  async function plan(MB, input, file, cfg) {
    const video = await input.getPrimaryVideoTrack();
    if (!video || !video.codec) return { skip: 'no-video' };

    const duration = await input.computeDuration();
    if (!(duration > 1)) return { skip: 'no-duration' };

    const audio = await input.getPrimaryAudioTrack();
    const srcW = video.displayWidth;
    const srcH = video.displayHeight;
    const bitrate = file.size * 8 / duration;
    let fps = 0;
    try { fps = (await video.computePacketStats(120)).averagePacketRate || 0; } catch (e) { /* unknown */ }

    const tooFast = fps > cfg.max_fps + 1;
    const webFriendly = video.codec === 'avc' && !video.rotation && srcH <= cfg.max_height && !tooFast
      && (!audio || audio.codec === 'aac');
    if (webFriendly && bitrate <= cfg.skip_below_bitrate) return { skip: 'already-small' };

    const height = even(Math.min(cfg.max_height, srcH));
    const width = even(srcW * height / srcH);
    const sourceVideoBits = Math.max(200000, bitrate - (audio ? 128000 : 0));
    const videoBitrate = Math.round(Math.min(cfg.video_bitrate, Math.max(400000, sourceVideoBits * 0.85)));

    const canVideo = await MB.canEncodeVideo('avc', { width: width, height: height, bitrate: videoBitrate });
    if (!canVideo) return { skip: 'no-h264-encoder' };

    let audioOptions = { discard: true };
    let audioBitrate = 0;
    if (audio) {
      if (audio.codec === 'aac') {
        audioOptions = {};
        audioBitrate = 128000;
      } else {
        const channels = Math.min(2, audio.numberOfChannels || 2);
        const canAudio = await MB.canEncodeAudio('aac', { numberOfChannels: channels, sampleRate: 48000, bitrate: cfg.audio_bitrate });
        if (!canAudio) return { skip: 'no-aac-encoder' };
        audioOptions = { codec: 'aac', bitrate: cfg.audio_bitrate, numberOfChannels: channels, sampleRate: 48000 };
        audioBitrate = cfg.audio_bitrate;
      }
    }

    const estimate = Math.round((videoBitrate + audioBitrate) * duration / 8 * 1.05);
    if (estimate > file.size * (1 - cfg.min_saving)) return { skip: 'not-smaller' };

    const videoOptions = {
      codec: 'avc',
      width: width,
      height: height,
      fit: 'fill',
      bitrate: videoBitrate,
      keyFrameInterval: cfg.keyframe_seconds,
      allowTransformationMetadata: false,
      forceTranscode: true,
    };
    if (tooFast) videoOptions.frameRate = cfg.max_fps;

    return { video: videoOptions, audio: audioOptions, estimate: estimate };
  }

  // ---------------------------------------------------------------- prepare

  function prepare(file, hooks) {
    hooks = hooks || {};
    let conversion = null;
    let cancelled = false;

    const promise = (async function () {
      const cfg = settings();
      if (!supported()) return original(file, 'unsupported');

      let MB;
      try { MB = await load(); } catch (e) { return original(file, 'load-failed'); }
      if (cancelled) throw cancelError();

      const key = 'v1-' + signature(file) + '-' + hash(JSON.stringify(cfg && [cfg.max_height, cfg.video_bitrate, cfg.audio_bitrate, cfg.max_fps, cfg.keyframe_seconds]));
      const dir = await cacheDir();
      if (dir) {
        sweep(dir, key);
        const hit = await cached(dir, key, file);
        if (hit) return { file: hit, compressed: true, identifier: identifierFor(hit, true, file), note: 'cached', cacheKey: key };
      }

      const input = new MB.Input({ formats: MB.ALL_FORMATS, source: new MB.BlobSource(file) });
      let output = null;
      let writable = null;
      try {
        const target = await plan(MB, input, file, cfg);
        if (target.skip) return original(file, target.skip);
        if (cancelled) throw cancelError();

        const toDisk = dir && (await freeBytes()) > target.estimate * 1.5;
        if (!toDisk && target.estimate > cfg.memory_limit_bytes) return original(file, 'no-space');

        let sink;
        if (toDisk) {
          await drop(dir, key);
          writable = await (await dir.getFileHandle(key + '.mp4', { create: true })).createWritable();
          sink = new MB.StreamTarget(writable, { chunked: true });
        } else {
          sink = new MB.BufferTarget();
        }
        output = new MB.Output({
          format: new MB.Mp4OutputFormat({ fastStart: toDisk ? 'reserve' : 'in-memory' }),
          target: sink,
        });

        conversion = await MB.Conversion.init({ input: input, output: output, tracks: 'primary', video: target.video, audio: target.audio });
        if (!conversion.isValid) {
          throw new Error('invalid conversion: ' + JSON.stringify((conversion.discardedTracks || []).map(function (t) { return t.reason; })));
        }
        const lostAudio = !target.audio.discard && (conversion.discardedTracks || []).some(function (t) { return t.track && t.track.type === 'audio'; });
        if (lostAudio) throw new Error('the audio track could not be converted');
        if (cancelled) throw cancelError();

        conversion.onProgress = function (ratio) {
          if (hooks.onProgress) hooks.onProgress(Math.min(1, ratio || 0), target.estimate);
        };
        await conversion.execute();

        let result;
        if (toDisk) {
          const stored = await (await dir.getFileHandle(key + '.mp4')).getFile();
          await writeMeta(dir, key, { done: true, size: stored.size, created: Date.now(), source: file.name });
          result = new File([stored], outputName(file.name), { type: 'video/mp4', lastModified: file.lastModified });
        } else {
          result = new File([output.target.buffer], outputName(file.name), { type: 'video/mp4', lastModified: file.lastModified });
        }

        if (!result.size || result.size > file.size * (1 - cfg.min_saving / 2)) {
          if (toDisk) await drop(dir, key);
          return original(file, 'not-smaller');
        }

        return { file: result, compressed: true, identifier: identifierFor(result, true, file), note: null, cacheKey: toDisk ? key : null };
      } catch (e) {
        if (writable) { try { await writable.abort(); } catch (err) { /* closed */ } }
        if (dir) await drop(dir, key);
        if (cancelled || (MB.ConversionCanceledError && e instanceof MB.ConversionCanceledError)) throw cancelError();
        if (window.console) console.warn('[RL] video compression skipped', e);
        return original(file, 'failed');
      } finally {
        try { input.dispose(); } catch (e) { /* disposed */ }
      }
    })();

    return {
      promise: promise,
      cancel: function () {
        cancelled = true;
        if (conversion) conversion.cancel().catch(function () { /* finished */ });
      },
    };
  }

  function cancelError() {
    const err = new Error('cancelled');
    err.cancelled = true;
    return err;
  }

  /** The upload of a converted file finished: the server has it, the local copy can go. */
  async function forget(cacheKey) {
    if (!cacheKey) return;
    const dir = await cacheDir();
    if (dir) await drop(dir, cacheKey);
  }

  RL.VideoPrep = {
    supported: supported,
    prepare: prepare,
    forget: forget,
    identifierFor: identifierFor,
  };
})(window, document);
