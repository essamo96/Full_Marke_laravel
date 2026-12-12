<?php

namespace App\Support\Library;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Pion\Laravel\ChunkUpload\Config\AbstractConfig;
use Pion\Laravel\ChunkUpload\Handler\ResumableJSUploadHandler;
use Pion\Laravel\ChunkUpload\Storage\ChunkStorage;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Bookkeeping around the parts of one resumable.js upload on the pion chunk disk.
 *
 * An upload is addressed by pion's file id (session + file name + resumableIdentifier), the same
 * id that names its parts directory, so every helper here finds exactly the parts the receiver
 * wrote. Requests of one upload are serialised with a cache lock; the merged result is remembered
 * for a few hours so a retried or re-tested chunk after the merge gets the same answer instead of
 * starting a new upload that can never complete.
 */
final class ChunkUploads
{
    private const LOCK_PREFIX = 'library:chunk-lock:';

    private const DONE_PREFIX = 'library:chunk-done:';

    private const PRUNE_GUARD = 'library:chunk-prune';

    /** Longer than the slowest merge (HandlesChunkedUploads::CHUNK_MERGE_TIME_LIMIT). */
    private const LOCK_SECONDS = 900;

    private const DONE_HOURS = 6;

    /** An empty directory younger than this may be one a chunk request is about to fill. */
    private const EMPTY_DIRECTORY_GRACE_SECONDS = 600;

    public static function isResumable(Request $request): bool
    {
        return ResumableJSUploadHandler::canBeUsedForRequest($request);
    }

    /** pion's id of this upload, null when the request does not name one. */
    public static function fileId(Request $request): ?string
    {
        $name = (string) $request->input('resumableFilename', '');
        $identifier = (string) $request->input('resumableIdentifier', '');
        if ($name === '' || $identifier === '') {
            return null;
        }

        $placeholder = new UploadedFile(sys_get_temp_dir().'/chunk-probe', $name, null, UPLOAD_ERR_NO_FILE, true);
        $handler = new ResumableChunkHandler($request, $placeholder, AbstractConfig::config());
        $extension = preg_quote(ChunkStorage::CHUNK_EXTENSION, '/');

        return preg_replace(['/\.\d+\.'.$extension.'$/', '/\.'.$extension.'$/'], '', $handler->getChunkFileName());
    }

    public static function partPath(string $fileId, int $number): string
    {
        return ChunkStorage::storage()->directoryForFile($fileId).$number.'.'.ChunkStorage::CHUNK_EXTENSION;
    }

    public static function partsOnDisk(string $fileId): int
    {
        $directory = rtrim(ChunkStorage::storage()->directoryForFile($fileId), '/');
        $disk = ChunkStorage::storage()->disk();

        return $disk->exists($directory) ? count($disk->files($directory)) : 0;
    }

    /**
     * Runs `$callback` while holding this upload's lock.
     *
     * @throws LockTimeoutException when another request of the same upload holds it longer than `$waitSeconds`
     */
    public static function locked(string $fileId, callable $callback, int $waitSeconds = 60): mixed
    {
        return Cache::lock(self::LOCK_PREFIX.md5($fileId), self::LOCK_SECONDS)->block($waitSeconds, $callback);
    }

    /** The answer the merge gave, while its file is still waiting in incoming/. */
    public static function completed(string $fileId): ?array
    {
        $key = self::DONE_PREFIX.md5($fileId);
        $payload = Cache::get($key);
        if (! is_array($payload) || empty($payload['path'])) {
            return null;
        }

        if (! Storage::disk(config('resource_library.disk', 'protected_videos'))->exists($payload['path'])) {
            Cache::forget($key);

            return null;
        }

        return $payload;
    }

    /** Remembers the merge result and removes the directories the merge left empty. */
    public static function finished(string $fileId, array $payload): void
    {
        Cache::put(self::DONE_PREFIX.md5($fileId), $payload, now()->addHours(self::DONE_HOURS));

        $storage = ChunkStorage::storage();
        $storage->deleteEmptyDirectories(dirname(rtrim($storage->directoryForFile($fileId), '/')));
    }

    /** Deletes the parts of an upload that will not be finished. Returns how many parts were removed. */
    public static function discard(string $fileId): int
    {
        $storage = ChunkStorage::storage();
        $directory = rtrim($storage->directoryForFile($fileId), '/');
        $parts = self::partsOnDisk($fileId);

        $storage->disk()->deleteDirectory($directory);
        $merged = $storage->mergedFilePathForFile($fileId);
        if ($storage->disk()->exists($merged)) {
            $storage->disk()->delete($merged);
        }
        $storage->deleteEmptyDirectories(dirname($directory));
        Cache::forget(self::DONE_PREFIX.md5($fileId));

        return $parts;
    }

    /**
     * Deletes parts (and half-merged files) older than `$hours`, then every empty directory of the
     * chunk area. Works without the scheduler: see pruneOccasionally().
     *
     * @return array{files: int, bytes: int, directories: int}
     */
    public static function prune(int $hours, bool $dryRun = false): array
    {
        $storage = ChunkStorage::storage();
        $disk = $storage->disk();
        $root = rtrim($storage->directory(), '/');
        $result = ['files' => 0, 'bytes' => 0, 'directories' => 0];

        if (! $disk->exists($root)) {
            return $result;
        }

        // directory ages are read before anything is deleted: removing an entry refreshes its parent's mtime
        $prefix = (string) $storage->getDiskPathPrefix();
        $directories = $disk->allDirectories($root);
        $modified = [];
        foreach ($directories as $directory) {
            $modified[$directory] = $prefix !== '' ? @filemtime($prefix.$directory) : false;
        }

        $cutoff = now()->subHours(max(1, $hours))->getTimestamp();
        $gone = [];
        foreach ($disk->allFiles($root) as $file) {
            try {
                if ($disk->lastModified($file) >= $cutoff) {
                    continue;
                }
                $result['bytes'] += $disk->size($file);
                $result['files']++;
                $gone[$file] = true;
                if (! $dryRun) {
                    $disk->delete($file);
                }
            } catch (Throwable) {
                // deleted meanwhile by the request that merged it
            }
        }

        usort($directories, fn (string $a, string $b) => substr_count($b, '/') <=> substr_count($a, '/'));
        $youngest = time() - self::EMPTY_DIRECTORY_GRACE_SECONDS;

        foreach ($directories as $directory) {
            if ($modified[$directory] === false || $modified[$directory] > $youngest) {
                continue;
            }
            $left = array_filter(
                array_merge($disk->files($directory), $disk->directories($directory)),
                fn (string $entry) => ! isset($gone[$entry]),
            );
            if ($left !== []) {
                continue;
            }
            $gone[$directory] = true;
            $result['directories']++;
            if (! $dryRun) {
                $disk->deleteDirectory($directory);
            }
        }

        return $result;
    }

    /**
     * At most once an hour, prunes stale parts after the response is sent. Keeps the chunk area
     * clean on hosts where `schedule:run` is not wired to cron.
     */
    public static function pruneOccasionally(): void
    {
        if (! Cache::add(self::PRUNE_GUARD, time(), now()->addHour())) {
            return;
        }

        defer(function () {
            try {
                $result = self::prune(self::staleHours());
                if ($result['files'] > 0 || $result['directories'] > 0) {
                    Log::info('library.upload.chunks-pruned', $result + ['via' => 'request']);
                }
            } catch (Throwable $e) {
                Log::warning('library.upload.chunk-prune-failed', ['error' => $e->getMessage()]);
            }
        });
    }

    public static function staleHours(): int
    {
        return max(1, (int) config('resource_library.upload.stale_chunk_hours', 24));
    }

    /** Log context of a chunk request. */
    public static function context(Request $request, array $extra = []): array
    {
        return array_merge(array_filter([
            'upload_id' => (string) $request->input('resumableIdentifier', ''),
            'chunk' => (int) $request->input('resumableChunkNumber', 0),
            'total_chunks' => (int) $request->input('resumableTotalChunks', 0),
            'chunk_bytes' => (int) $request->input('resumableCurrentChunkSize', 0),
            'file_bytes' => (int) $request->input('resumableTotalSize', 0),
            'file_name' => mb_substr((string) $request->input('resumableFilename', ''), 0, 120),
            'storage_mode' => (string) $request->input('storage_mode', ''),
            'admin_id' => Auth::guard('admin')->id(),
            'teacher_id' => Auth::guard('teacher')->id(),
            'ip' => $request->ip(),
        ], fn ($value) => $value !== null && $value !== '' && $value !== 0), $extra);
    }
}
