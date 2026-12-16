<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class StudentPlayerChromeTest extends TestCase
{
    public function test_mobile_controls_are_a_bottom_column_not_a_wrapping_cluster(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 2).'/public/assets/js/student-secure-media-player.js');

        $this->assertStringContainsString('smp-ctrl-row', $js);
        $this->assertStringContainsString('flex-direction:column', $js);
        $this->assertStringContainsString('flex-wrap:nowrap', $js);
        $this->assertStringContainsString('bottom:84px', $js);
        $this->assertStringContainsString('width:44px;height:44px', $js);
        $this->assertStringContainsString('smp-save-short', $js);
        $this->assertStringContainsString('fillPair', $js);
        $this->assertStringContainsString('requestMediaPlay', $js);
        $this->assertStringContainsString('playFromUserTap', $js);
        $this->assertStringContainsString('isVideoPlaying', $js);
        $this->assertStringContainsString('opts.initialQuality', $js);
        $this->assertStringNotContainsString('flex:1 1 100%;order:8', $js);
        $this->assertDoesNotMatchRegularExpression('/\.smp-controls\{[^}]*flex-wrap:wrap/', $js);
    }

    public function test_mobile_modal_centers_the_player_instead_of_pinning_it_to_the_top(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2).'/public/assets/css/student-resources.css');

        $this->assertStringContainsString('align-items: center', $css);
        $this->assertStringContainsString('min-height: 0', $css);
        $this->assertStringContainsString('transform: none !important', $css);
        $this->assertDoesNotMatchRegularExpression(
            '/#lessonMediaModal \.modal-content\s*\{[^}]*min-height:\s*100dvh/',
            $css
        );
    }

    public function test_saved_lectures_play_their_stored_rendition_without_switching_to_the_network(): void
    {
        $root = dirname(__DIR__, 2).'/public/assets/js/';
        $player = (string) file_get_contents($root.'student-secure-media-player.js');
        $shelf = (string) file_get_contents($root.'student-hls-shelf.js');

        // The saved rendition's playlist is loaded directly (single level, no ABR hop).
        $this->assertStringContainsString('savedQuality(opts.resourceId)', $player);
        $this->assertStringContainsString("hls.loadSource(sourceUrl(session))", $player);
        $this->assertStringContainsString('variant_urls', $player);
        // Saving no longer makes the player prefetch ten minutes in parallel with the save.
        $this->assertStringNotContainsString('maxBufferLength = 600', $player);

        // Cache opened once; save progress counts finished segments, so it never goes backwards.
        $this->assertStringContainsString('cachePromise', $shelf);
        $this->assertStringContainsString('progress(finished, segments.length)', $shelf);
        $this->assertStringNotContainsString('progress(index + 1', $shelf);
    }

    public function test_loading_and_buffer_bars_follow_the_playhead_not_the_whole_video(): void
    {
        $player = (string) file_get_contents(dirname(__DIR__, 2).'/public/assets/js/student-secure-media-player.js');

        // The loading bar is milestone based and readiness is measured ahead of the playhead.
        $this->assertStringContainsString('stage: function (ratio, text)', $player);
        $this->assertStringContainsString('READY_AHEAD_SECONDS', $player);
        $this->assertStringNotContainsString('video.buffered.end(video.buffered.length - 1) / video.duration', $player);
        // A cancelled touch on the seek bar no longer freezes it.
        $this->assertStringContainsString("seek.addEventListener('pointercancel'", $player);
    }

    public function test_rebuffer_spinner_shows_when_playback_waits_on_student_and_admin(): void
    {
        $root = dirname(__DIR__, 2).'/public/assets/';
        $player = (string) file_get_contents($root.'js/student-secure-media-player.js');
        $admin = (string) file_get_contents($root.'js/resource-library/rl-panels.js');
        $css = (string) file_get_contents($root.'css/resource-library.css');

        $this->assertStringContainsString('smp-rebuffer', $player);
        $this->assertStringContainsString('setBuffering', $player);
        $this->assertStringContainsString("addEventListener('waiting'", $player);
        $this->assertStringContainsString('START_AHEAD_SECONDS', $player);
        $this->assertStringContainsString('tryAutoStart', $player);
        $this->assertStringContainsString('YT.PlayerState.BUFFERING', $player);
        $this->assertDoesNotMatchRegularExpression(
            '/FRAG_LOADED, function \(_ev, data\) \{[^}]*markReady\(\)/',
            $player
        );

        $this->assertStringContainsString('rl-rebuffer', $admin);
        $this->assertStringContainsString("addEventListener('waiting'", $admin);
        $this->assertStringContainsString('.rl-rebuffer.is-on', $css);
    }

    public function test_weak_internet_player_and_offline_shelf_optimizations_are_wired(): void
    {
        $root = dirname(__DIR__, 2).'/public/assets/js/';
        $player = (string) file_get_contents($root.'student-secure-media-player.js');
        $shelf = (string) file_get_contents($root.'student-hls-shelf.js');
        $watermark = (string) file_get_contents($root.'secure-watermark.js');

        // Weak-network hls.js tuning: deeper buffer, conservative ABR, always-on Cache Storage loader.
        $this->assertStringContainsString('fragLoadingTimeOut: 60000', $player);
        $this->assertStringContainsString('abrBandWidthUpFactor: 0.35', $player);
        $this->assertStringContainsString('abrEwmaDefaultEstimate: 120000', $player);
        $this->assertStringContainsString('backBufferLength:', $player);
        $this->assertStringContainsString('startLevel: 0', $player);
        $this->assertStringContainsString('testBandwidth: false', $player);
        $this->assertStringContainsString("window.addEventListener('online'", $player);
        $this->assertStringContainsString('setAvailableQualities', $player);
        $this->assertStringContainsString('data-q="low"', $player);
        $this->assertStringContainsString('data-q="high"', $player);
        $this->assertStringContainsString("return 'saver';", $player);
        $this->assertStringContainsString('smpQualityV3', $player);
        $this->assertStringContainsString('StudentHlsShelf.loader(Hls, opts.resourceId)', $player);
        $this->assertStringContainsString('if (!isWeakConnection()) return;', $player);
        $this->assertStringContainsString('START_AHEAD_SECONDS = isWeakConnection() ? 3 : 1', $player);
        $this->assertStringContainsString('maxBufferLength: weak ? 20 : 30', $player);
        $this->assertStringContainsString('if (!paused) return;', $player);
        $this->assertStringContainsString('setBufferedRanges', $player);
        $this->assertStringContainsString('smp-played-fill', $player);
        $this->assertStringContainsString('is-preparing', $player);
        $this->assertStringContainsString('syncBufferTarget', $player);
        $this->assertStringContainsString('rgba(255,255,255,.78)', $player);
        $this->assertStringContainsString("variantUrl(s, 'saver')", $player);
        $this->assertStringNotContainsString('prefetchFirstHlsSegment', $player);
        $this->assertStringNotContainsString('StudentHlsShelf.has(opts.resourceId)) {', $player);

        // Always-on play cache + resumable offline shelf supporting saver 360p.
        $this->assertStringContainsString('fetchWithRetry', $shelf);
        $this->assertStringContainsString('cache.match(key)', $shelf);
        $this->assertStringContainsString('Network starts immediately', $shelf);
        $load = substr($shelf, (int) strpos($shelf, 'ShelfLoader.prototype.load'));
        $this->assertLessThan(
            strpos($load, 'cache.match(key)'),
            strpos($load, 'Base.prototype.load.call(self'),
            'segment download must start before the cache lookup finishes'
        );
        $this->assertStringContainsString('Always-on play cache', $shelf);
        $this->assertStringContainsString('/\\/saver\\//', $shelf);

        // Watermark sleeps during stationary dwell instead of 60fps repainting over video.
        $this->assertStringContainsString('pose.dwelling', $watermark);
        $this->assertStringContainsString('pose.dwellRemaining', $watermark);
    }
}
