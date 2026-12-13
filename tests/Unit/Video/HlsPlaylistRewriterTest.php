<?php

namespace Tests\Unit\Video;

use App\Services\Video\HlsPlaylistRewriter;
use PHPUnit\Framework\TestCase;

class HlsPlaylistRewriterTest extends TestCase
{
    public function test_master_playlist_points_at_protected_variant_urls(): void
    {
        $src = implode("\n", [
            '#EXTM3U',
            '#EXT-X-STREAM-INF:BANDWIDTH=600000,RESOLUTION=854x480',
            'low/index.m3u8',
            '#EXT-X-STREAM-INF:BANDWIDTH=3500000,RESOLUTION=1920x1080',
            'high/index.m3u8',
        ]);

        $out = (new HlsPlaylistRewriter)->rewriteMaster(
            $src,
            fn (string $rendition) => 'https://app.test/hls/'.$rendition.'/index.m3u8?st=tok',
        );

        $this->assertStringContainsString('https://app.test/hls/low/index.m3u8?st=tok', $out);
        $this->assertStringContainsString('https://app.test/hls/high/index.m3u8?st=tok', $out);
        $this->assertStringStartsWith('#EXT-X-STREAM-INF', explode("\n", $out)[1]);
        $this->assertSame('https://app.test/hls/low/index.m3u8?st=tok', explode("\n", $out)[2]);
    }

    public function test_variant_playlist_rewrites_key_and_segments(): void
    {
        $src = implode("\n", [
            '#EXTM3U',
            '#EXT-X-KEY:METHOD=AES-128,URI="key",IV=0x1',
            '#EXTINF:4.0,',
            'seg_0000.ts',
            '#EXTINF:4.0,',
            'seg_0001.ts',
            '#EXT-X-ENDLIST',
        ]);

        $out = (new HlsPlaylistRewriter)->rewriteVariant(
            $src,
            fn (string $segment) => 'https://app.test/seg/'.$segment.'?st=tok',
            'https://app.test/key?st=tok',
        );

        $this->assertStringContainsString('URI="https://app.test/key?st=tok"', $out);
        $this->assertStringContainsString('https://app.test/seg/seg_0000.ts?st=tok', $out);
        $this->assertStringContainsString('https://app.test/seg/seg_0001.ts?st=tok', $out);
        $this->assertStringNotContainsString("\nseg_0000.ts\n", "\n".$out."\n");
        $this->assertStringNotContainsString('URI="key"', $out);
    }

    public function test_ignores_unknown_uris_instead_of_passing_disk_paths_through(): void
    {
        $rewriter = new HlsPlaylistRewriter;
        $this->assertNull($rewriter->renditionFromUri('../keys/secret'));
        $this->assertNull($rewriter->segmentFromUri('../keys/secret.key'));
        $this->assertNull($rewriter->segmentFromUri('seg_abc.ts'));
        $this->assertSame('low', $rewriter->renditionFromUri('/tmp/uuid/low/index.m3u8'));
        $this->assertSame('saver', $rewriter->renditionFromUri('/tmp/uuid/saver/index.m3u8'));
        $this->assertSame('seg_0012.ts', $rewriter->segmentFromUri('/tmp/uuid/low/seg_0012.ts'));
    }
}
