<?php

namespace App\Services\Video;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves bytes from the protected_videos disk after the caller has already
 * authorized the request. MP4 and HLS .ts may use X-Accel / X-Sendfile;
 * AES-128 keys must call this with $allowAccel = false (or not use it at all).
 */
final class ProtectedMediaSender
{
    /**
     * @param  array<string, string>  $extraHeaders
     */
    public function send(
        string $relative,
        string $contentType,
        string $cacheControl,
        bool $allowAccel = true,
        array $extraHeaders = [],
    ): Response {
        $relative = $this->safeRelative($relative);
        $disk = Storage::disk((string) config('resource_library.disk', 'protected_videos'));
        abort_unless($disk->exists($relative), 404);

        $headers = array_merge([
            'Content-Type' => $contentType,
            'Cache-Control' => $cacheControl,
            'X-Content-Type-Options' => 'nosniff',
        ], $extraHeaders);

        $accel = $allowAccel ? (string) config('resource_library.video.accel', 'none') : 'none';
        $absolute = $disk->path($relative);

        if ($accel === 'nginx') {
            $prefix = '/'.trim((string) config('resource_library.video.accel_uri_prefix', '/internal-protected-videos'), '/');

            return response('', 200, $headers + [
                'X-Accel-Redirect' => $prefix.'/'.$relative,
            ]);
        }

        if ($accel === 'litespeed') {
            $prefix = '/'.trim((string) config('resource_library.video.accel_uri_prefix', '/internal-protected-videos'), '/');

            return response('', 200, $headers + [
                'X-LiteSpeed-Location' => $prefix.'/'.$relative,
            ]);
        }

        if ($accel === 'apache') {
            return response('', 200, $headers + [
                'X-Sendfile' => $absolute,
            ]);
        }

        $response = response()->file($absolute, $headers);
        $response->headers->set('Cache-Control', $cacheControl);

        return $response;
    }

    public function safeRelative(string $relative): string
    {
        $relative = str_replace('\\', '/', ltrim($relative, '/'));
        abort_if($relative === '' || str_contains($relative, '..'), 404);

        return $relative;
    }
}
