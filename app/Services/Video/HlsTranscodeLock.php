<?php

namespace App\Services\Video;

/**
 * Process-level exclusive lock so only one FFmpeg transcode runs at a time.
 * flock is released automatically if the worker process dies, unlike a cache lock.
 */
final class HlsTranscodeLock
{
    /** @var resource|null */
    private $handle = null;

    public function __construct(private readonly string $path) {}

    public static function fromConfig(): self
    {
        $path = (string) config('resource_library.video.lock_path', storage_path('app/hls-transcode.lock'));

        return new self($path);
    }

    public function acquire(): bool
    {
        $dir = dirname($this->path);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $handle = fopen($this->path, 'c+');
        if ($handle === false) {
            return false;
        }

        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return false;
        }

        $this->handle = $handle;
        ftruncate($handle, 0);
        fwrite($handle, (string) getmypid());
        fflush($handle);

        return true;
    }

    public function release(): void
    {
        if (! is_resource($this->handle)) {
            return;
        }

        flock($this->handle, LOCK_UN);
        fclose($this->handle);
        $this->handle = null;
    }

    public function __destruct()
    {
        $this->release();
    }
}
