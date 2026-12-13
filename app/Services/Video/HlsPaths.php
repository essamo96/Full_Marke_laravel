<?php

namespace App\Services\Video;

use App\Models\SubjectResource;

/**
 * Relative paths on the protected_videos disk.
 *
 *   resources/{uuid}.mp4          original
 *   resources/{uuid}/hls/         playlists + segments (published atomically)
 *   keys/{uuid}.key               AES-128 key, kept outside the segment folder
 *   tmp/{uuid}/                   work directory, always deleted after the job
 */
final class HlsPaths
{
    private readonly string $libraryDirectory;

    /** @var array<string, mixed> */
    private readonly array $hls;

    /**
     * @param  array<string, mixed>|null  $hls
     */
    public function __construct(?string $libraryDirectory = null, ?array $hls = null)
    {
        $this->libraryDirectory = $libraryDirectory ?? (string) config('resource_library.directory', 'resources');
        $this->hls = $hls ?? (array) config('resource_library.video.hls');
    }

    public static function fromConfig(): self
    {
        return new self;
    }

    public function uuidFromUrl(string $url): string
    {
        return pathinfo($url, PATHINFO_FILENAME);
    }

    public function uuidFromResource(SubjectResource $resource): string
    {
        return $this->uuidFromUrl((string) $resource->url);
    }

    public function tmpDir(string $uuid): string
    {
        return $this->hlsDirName('tmp_directory', 'tmp').'/'.$uuid;
    }

    public function hlsDir(string $uuid): string
    {
        return $this->libraryDirectory.'/'.$uuid.'/'.$this->hlsDirName('directory', 'hls');
    }

    public function resourceDir(string $uuid): string
    {
        return $this->libraryDirectory.'/'.$uuid;
    }

    public function keyPath(string $uuid): string
    {
        return $this->hlsDirName('keys_directory', 'keys').'/'.$uuid.'.key';
    }

    public function keyInfoPath(string $uuid): string
    {
        return $this->tmpDir($uuid).'/key.info';
    }

    public function masterPath(string $uuid): string
    {
        return $this->hlsDir($uuid).'/'.$this->fileName('master_name', 'master.m3u8');
    }

    public function variantIndex(string $uuid, string $rendition): string
    {
        return $this->hlsDir($uuid).'/'.$rendition.'/'.$this->fileName('index_name', 'index.m3u8');
    }

    public function allowedRenditions(): array
    {
        $allowed = $this->hls['allowed_renditions'] ?? ['saver', 'low', 'high'];

        return array_values(array_map('strval', $allowed));
    }

    public function segmentPattern(): string
    {
        return $this->fileName('segment_pattern', 'seg_%04d.ts');
    }

    public function segmentRegex(): string
    {
        return (string) ($this->hls['segment_regex'] ?? 'seg_\d{4}');
    }

    private function hlsDirName(string $key, string $default): string
    {
        return trim((string) ($this->hls[$key] ?? $default), '/');
    }

    private function fileName(string $key, string $default): string
    {
        return (string) ($this->hls[$key] ?? $default);
    }
}
