<?php

namespace App\Services\Video;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Temp dir, AES key, and atomic publish of HLS output onto the protected disk.
 * The temp folder is deleted on every path: success after the move, failure, or crash retry.
 */
final class HlsArtifactStore
{
    public function __construct(private readonly HlsPaths $paths) {}

    public static function fromConfig(): self
    {
        return new self(HlsPaths::fromConfig());
    }

    public function paths(): HlsPaths
    {
        return $this->paths;
    }

    public function disk(): FilesystemAdapter
    {
        return Storage::disk((string) config('resource_library.disk', 'protected_videos'));
    }

    public function absolute(string $relative): string
    {
        return $this->disk()->path($relative);
    }

    public function prepareTmp(string $uuid, array $renditions): string
    {
        $this->purgeTmp($uuid);

        $tmp = $this->paths->tmpDir($uuid);
        $abs = $this->absolute($tmp);
        foreach ($renditions as $name) {
            $dir = $abs.DIRECTORY_SEPARATOR.$name;
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
        }

        return $abs;
    }

    public function writeKey(string $uuid): string
    {
        $relative = $this->paths->keyPath($uuid);
        $abs = $this->absolute($relative);
        $dir = dirname($abs);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($abs, random_bytes(16));
        @chmod($abs, 0600);

        return $abs;
    }

    public function writeKeyInfo(string $uuid, string $keyAbsolute): string
    {
        $relative = $this->paths->keyInfoPath($uuid);
        $abs = $this->absolute($relative);
        $uri = (string) config('resource_library.video.hls.key_uri', 'key');
        $body = $uri."\n".$this->ffmpegPath($keyAbsolute)."\n";
        file_put_contents($abs, $body);

        return $abs;
    }

    /**
     * Move tmp/{uuid} → resources/{uuid}/hls. Only called after FFmpeg succeeded.
     * Always deletes tmp afterwards, including if the move was a copy fallback.
     */
    public function publish(string $uuid): void
    {
        $tmpRel = $this->paths->tmpDir($uuid);
        $destRel = $this->paths->hlsDir($uuid);
        $tmpAbs = $this->absolute($tmpRel);
        $destAbs = $this->absolute($destRel);

        if (! is_dir($tmpAbs) || ! is_file($tmpAbs.DIRECTORY_SEPARATOR.'master.m3u8')) {
            $this->purgeTmp($uuid);
            throw HlsTranscodeException::fatal('FFmpeg finished but the HLS master playlist is missing.');
        }

        $parent = dirname($destAbs);
        if (! is_dir($parent)) {
            mkdir($parent, 0755, true);
        }

        if (is_dir($destAbs)) {
            File::deleteDirectory($destAbs);
        }

        $moved = @rename($tmpAbs, $destAbs);
        if (! $moved) {
            File::copyDirectory($tmpAbs, $destAbs);
        }

        $this->purgeTmp($uuid);
    }

    public function purgeTmp(string $uuid): void
    {
        $relative = $this->paths->tmpDir($uuid);
        $this->deleteDirectory($relative);
    }

    public function purgePublished(string $uuid): void
    {
        if ($uuid === '') {
            return;
        }

        $this->deleteDirectory($this->paths->hlsDir($uuid));
        $parent = $this->paths->resourceDir($uuid);
        $this->deleteDirectoryIfEmpty($parent);

        try {
            $this->disk()->delete($this->paths->keyPath($uuid));
        } catch (Throwable) {
            //
        }

        $this->purgeTmp($uuid);
    }

    public function purgeForUrl(string $url): void
    {
        if ($url === '' || preg_match('#^https?://#i', $url)) {
            return;
        }

        $this->purgePublished($this->paths->uuidFromUrl($url));
    }

    public function masterExists(string $uuid): bool
    {
        return $this->disk()->exists($this->paths->masterPath($uuid));
    }

    public function outputLooksComplete(string $uuid): bool
    {
        if (! $this->masterExists($uuid)) {
            return false;
        }

        foreach ($this->paths->allowedRenditions() as $rendition) {
            if (! $this->disk()->exists($this->paths->variantIndex($uuid, $rendition))) {
                return false;
            }
        }

        return $this->disk()->exists($this->paths->keyPath($uuid));
    }

    private function deleteDirectory(string $relative): void
    {
        try {
            $this->disk()->deleteDirectory($relative);
        } catch (Throwable) {
            //
        }

        $abs = $this->absolute($relative);
        if (is_dir($abs)) {
            File::deleteDirectory($abs);
        }
    }

    private function deleteDirectoryIfEmpty(string $relative): void
    {
        $abs = $this->absolute($relative);
        if (! is_dir($abs)) {
            return;
        }

        $items = array_diff(scandir($abs) ?: [], ['.', '..']);
        if ($items === []) {
            @rmdir($abs);
        }
    }

    private function ffmpegPath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
