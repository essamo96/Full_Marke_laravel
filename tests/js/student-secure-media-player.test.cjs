/*
 * Scenario test for public/assets/js/student-secure-media-player.js — the
 * student lesson video player (engineHls / onRepeatedStall).
 *
 *   node --test tests/js/student-secure-media-player.test.cjs
 *
 * Regression for: when the player is running a FIXED single-variant HLS
 * playlist (the student explicitly picked "low" or "high"), a run of real
 * rebuffers used to call applyHlsQuality(hls, 'saver'), which only flips
 * hls.currentLevel on the *already loaded* levels array. A single-variant
 * playlist only ever has one level (its own), so that was a no-op: the
 * student saw a "switched to 360p" toast while the stream kept stuttering
 * on the same rendition. The fix detects that case and reloads the saver
 * variant's own playlist instead.
 *
 * It also regresses the stricter bug this exposed: the whole recovery path
 * used to be gated behind isWeakConnection() (Network Information API),
 * which does not exist at all in Safari/Firefox — on those browsers a real,
 * repeated stall run never triggered any recovery.
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM, VirtualConsole } = require('jsdom');

const SRC_PATH = path.join(__dirname, '../../public/assets/js/student-secure-media-player.js');
const src = fs.readFileSync(SRC_PATH, 'utf8');

function makeFakeHls(levels) {
  const listeners = {};
  const hls = {
    levels,
    currentLevel: -1,
    nextLevel: -1,
    loadLevel: -1,
    autoLevelCapping: -1,
    config: {},
    loadSourceCalls: [],
    attachMedia() { setImmediate(() => hls.trigger('hlsMediaAttached')); },
    loadSource(url) { hls.loadSourceCalls.push(url); },
    startLoad() {},
    destroy() {},
    on(ev, cb) { (listeners[ev] = listeners[ev] || []).push(cb); },
    once(ev, cb) {
      const wrap = (...args) => { hls.off(ev, wrap); cb(...args); };
      hls.on(ev, wrap);
    },
    off(ev, cb) {
      if (!listeners[ev]) return;
      listeners[ev] = listeners[ev].filter((f) => f !== cb);
    },
    trigger(ev, data) { (listeners[ev] || []).slice().forEach((cb) => cb(ev, data)); },
  };
  return hls;
}

const settle = async (n = 10) => { for (let i = 0; i < n; i++) await new Promise((r) => setImmediate(r)); };

/** Mounts the player against a fake single-level HLS source ("low"/480p only). */
function setup() {
  const virtualConsole = new VirtualConsole();
  virtualConsole.on('jsdomError', () => {}); // silence jsdom's "not implemented: play()" noise

  const dom = new JSDOM('<!doctype html><html><body><div id="stage"></div></body></html>', {
    url: 'https://full-mark-academy.test/student/resources',
    virtualConsole,
    runScripts: 'dangerously',
  });
  const { window } = dom;
  window.matchMedia = () => ({ matches: false }); // desktop, not mobile/touch
  window.localStorage.setItem('smpQualityV3', '1');
  window.localStorage.setItem('smpQuality', 'low'); // deterministic starting quality

  const session = {
    kind: 'hls',
    master_url: '/student/videos/1/hls/master.m3u8',
    variant_urls: {
      saver: '/student/videos/1/hls/saver/index.m3u8',
      low: '/student/videos/1/hls/low/index.m3u8',
    },
    hls_renditions: ['saver', 'low'],
    heartbeat_url: '/student/videos/1/heartbeat',
    heartbeat_interval: 120,
    can_save: false,
  };

  window.fetch = async (url) => {
    if (String(url).indexOf('/start') !== -1) return { ok: true, json: async () => session };
    return { ok: true, json: async () => ({}) };
  };

  // A fixed single-variant playlist only ever reports its own rendition as a
  // level — this is the shape that exposed the bug.
  const fakeHls = makeFakeHls([{ height: 480 }]);
  function FakeHls(cfg) { fakeHls.config = cfg || {}; return fakeHls; }
  FakeHls.isSupported = () => true;
  FakeHls.Events = {
    MEDIA_ATTACHED: 'hlsMediaAttached',
    MANIFEST_PARSED: 'hlsManifestParsed',
    LEVEL_SWITCHED: 'hlsLevelSwitched',
    ERROR: 'hlsError',
    FRAG_LOADED: 'hlsFragLoaded',
  };
  FakeHls.ErrorTypes = { NETWORK_ERROR: 'networkError', MEDIA_ERROR: 'mediaError' };
  FakeHls.DefaultConfig = {};
  window.Hls = FakeHls;

  vm.runInContext(src, dom.getInternalVMContext());

  return { window, dom, fakeHls };
}

async function mountAndReachStallGate({ window, dom, fakeHls }) {
  const container = window.document.getElementById('stage');
  const destroy = window.mountSecureMediaPlayer({
    container,
    resourceId: 1,
    kind: 'hls',
    startUrl: '/student/videos/1/start',
    csrfToken: 'tok',
    onError() {},
  });

  await settle();
  fakeHls.trigger('hlsManifestParsed'); // pins currentLevel, matching real boot
  await settle(5);

  const video = container.querySelector('video');
  Object.defineProperty(video, 'paused', { value: false, configurable: true });
  Object.defineProperty(video, 'seeking', { value: false, configurable: true });
  Object.defineProperty(video, 'currentTime', { value: 50, configurable: true });
  Object.defineProperty(video, 'duration', { value: 600, configurable: true });

  return { video, destroy };
}

test('a real repeated-stall run reloads the saver playlist when the loaded levels have no saver rendition', async () => {
  const ctx = setup();
  const { video, destroy } = await mountAndReachStallGate(ctx);

  assert.equal(ctx.fakeHls.loadSourceCalls.length, 1);
  assert.match(ctx.fakeHls.loadSourceCalls[0], /\/low\//, 'boots from the fixed "low" (480p) variant');

  // Three genuine stalls inside the 45s window with ~0s buffered ahead is the
  // exact signal onRepeatedStall() requires before it acts.
  for (let i = 0; i < 3; i++) video.dispatchEvent(new ctx.window.Event('waiting'));
  await settle(5);

  assert.equal(ctx.fakeHls.loadSourceCalls.length, 2, 'must reload — flipping currentLevel alone would be a no-op');
  assert.match(ctx.fakeHls.loadSourceCalls[1], /\/saver\//, 'the reload must target the saver (360p) variant');

  destroy();
});

test('the recovery path reacts to a real stall run even without a Network Information API reading', async () => {
  // Regression for gating the whole recovery function behind isWeakConnection():
  // navigator.connection does not exist in Safari/Firefox at all, and jsdom
  // (like those browsers) has no navigator.connection either — so this test
  // only passes if the recovery logic no longer depends on that API.
  const ctx = setup();
  assert.equal(ctx.window.navigator.connection, undefined, 'sanity check: no Network Information API in this environment');
  const { video, destroy } = await mountAndReachStallGate(ctx);

  for (let i = 0; i < 3; i++) video.dispatchEvent(new ctx.window.Event('waiting'));
  await settle(5);

  assert.equal(ctx.fakeHls.loadSourceCalls.length, 2, 'recovery must have fired without any connection-speed API');
  destroy();
});
