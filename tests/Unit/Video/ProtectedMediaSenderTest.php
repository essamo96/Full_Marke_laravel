<?php

namespace Tests\Unit\Video;

use App\Services\Video\ProtectedMediaSender;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ProtectedMediaSenderTest extends TestCase
{
    public function test_nginx_accel_sets_x_accel_redirect_and_not_x_sendfile(): void
    {
        Storage::fake('protected_videos');
        Storage::disk('protected_videos')->put('resources/clip.mp4', 'mp4-bytes');
        config([
            'resource_library.disk' => 'protected_videos',
            'resource_library.video.accel' => 'nginx',
            'resource_library.video.accel_uri_prefix' => '/internal-protected-videos',
        ]);

        $response = app(ProtectedMediaSender::class)->send(
            'resources/clip.mp4',
            'video/mp4',
            'private, max-age=120',
            allowAccel: true,
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(
            '/internal-protected-videos/resources/clip.mp4',
            $response->headers->get('X-Accel-Redirect'),
        );
        $this->assertNull($response->headers->get('X-Sendfile'));
        $this->assertSame('video/mp4', $response->headers->get('Content-Type'));
    }

    public function test_keys_can_disable_accel(): void
    {
        Storage::fake('protected_videos');
        Storage::disk('protected_videos')->put('keys/clip.key', 'sixteen-byte-key');
        config([
            'resource_library.disk' => 'protected_videos',
            'resource_library.video.accel' => 'nginx',
        ]);

        $response = app(ProtectedMediaSender::class)->send(
            'keys/clip.key',
            'application/octet-stream',
            'no-store, private',
            allowAccel: false,
        );

        $this->assertNull($response->headers->get('X-Accel-Redirect'));
        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
    }

    public function test_litespeed_accel_sets_x_litespeed_location(): void
    {
        Storage::fake('protected_videos');
        Storage::disk('protected_videos')->put('resources/u1/hls/saver/seg_0000.ts', 'ts-bytes');
        config([
            'resource_library.disk' => 'protected_videos',
            'resource_library.video.accel' => 'litespeed',
            'resource_library.video.accel_uri_prefix' => '/internal-protected-videos',
        ]);

        $response = app(ProtectedMediaSender::class)->send(
            'resources/u1/hls/saver/seg_0000.ts',
            'video/mp2t',
            'private, max-age=3600, immutable',
            allowAccel: true,
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(
            '/internal-protected-videos/resources/u1/hls/saver/seg_0000.ts',
            $response->headers->get('X-LiteSpeed-Location'),
        );
        $this->assertNull($response->headers->get('X-Accel-Redirect'));
        $this->assertNull($response->headers->get('X-Sendfile'));
    }

    public function test_path_traversal_is_rejected(): void
    {
        $this->expectException(HttpException::class);

        app(ProtectedMediaSender::class)->safeRelative('../secrets.key');
    }
}
