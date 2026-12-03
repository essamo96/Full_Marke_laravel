<?php

namespace App\Services\Video;

use App\Enums\HlsStatus;
use App\Jobs\ProcessLessonVideo;
use App\Models\SubjectResource;
use App\Support\Library\VideoUploadRules;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Queue a two-rendition HLS transcode after a video is ingested. processing_status
 * stays `ready` so students keep the original MP4 until hls_status becomes ready.
 *
 * Status is written with a column-targeted UPDATE (never Model::save() on a
 * hydrated library row). A withCount alias such as views_count, or a leftover
 * cursor, must not leak into the UPDATE or the whole artisan batch dies.
 */
class HlsTranscodeDispatcher
{
    private static ?bool $hasHlsStatusColumn = null;

    public function enabled(): bool
    {
        return (bool) config('resource_library.video.enabled', true);
    }

    public function queue(SubjectResource $resource, bool $force = false): bool
    {
        if (! $this->shouldQueue($resource)) {
            return false;
        }

        $status = $this->statusOf($resource);

        if (! $force && in_array($status, [HlsStatus::Ready, HlsStatus::Queued, HlsStatus::Processing], true)) {
            return false;
        }

        try {
            $this->persist($resource, [
                'hls_status' => HlsStatus::Queued,
                'hls_progress' => 0,
                'hls_error' => null,
            ]);
        } catch (Throwable $e) {
            $this->logFailure('status_update', $resource, $e);

            return false;
        }

        try {
            $this->dispatch($resource->id);
        } catch (Throwable $e) {
            $this->logFailure('dispatch', $resource, $e);
            $this->revertToFailed($resource, $e);

            return false;
        }

        return true;
    }

    /**
     * File replaced or relinked: drop HLS columns so start() keeps serving MP4,
     * then transcode the new bytes.
     */
    public function queueReplacement(SubjectResource $resource): void
    {
        if (! $resource->isVideo() || $resource->storageMode() === SubjectResource::STORAGE_MP4) {
            if ($resource->isVideo() && $resource->storageMode() === SubjectResource::STORAGE_MP4) {
                try {
                    $this->persist($resource, [
                        'hls_status' => HlsStatus::None,
                        'hls_progress' => 0,
                        'hls_error' => null,
                        'hls_path' => null,
                        'encryption_key_path' => null,
                        'hls_renditions' => null,
                        'hls_ready_at' => null,
                    ]);
                } catch (Throwable) {
                }
            }

            return;
        }

        $queued = $this->enabled();

        try {
            $this->persist($resource, [
                'hls_status' => $queued ? HlsStatus::Queued : HlsStatus::None,
                'hls_progress' => 0,
                'hls_error' => null,
                'hls_path' => null,
                'encryption_key_path' => null,
                'hls_renditions' => null,
                'hls_ready_at' => null,
            ]);
        } catch (Throwable $e) {
            $this->logFailure('replacement_status', $resource, $e);

            return;
        }

        if (! $queued) {
            return;
        }

        try {
            $this->dispatch($resource->id);
        } catch (Throwable $e) {
            $this->logFailure('replacement_dispatch', $resource, $e);
            $this->revertToFailed($resource, $e);
        }
    }

    private function shouldQueue(SubjectResource $resource): bool
    {
        return $this->enabled()
            && $resource->isVideo()
            && $resource->storageMode() !== SubjectResource::STORAGE_MP4
            && VideoUploadRules::allowsEncryptedQueue($resource);
    }

    private function statusOf(SubjectResource $resource): HlsStatus
    {
        return $resource->hls_status instanceof HlsStatus
            ? $resource->hls_status
            : HlsStatus::tryFrom((string) $resource->hls_status) ?? HlsStatus::None;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function persist(SubjectResource $resource, array $values): void
    {
        self::$hasHlsStatusColumn ??= Schema::hasColumn($resource->getTable(), 'hls_status');
        if (! self::$hasHlsStatusColumn) {
            throw new \RuntimeException(
                'Unknown column hls_status on '.$resource->getTable().'. Run: php artisan migrate'
            );
        }

        $row = [];
        foreach ($values as $key => $value) {
            $row[$key] = $value instanceof \BackedEnum ? $value->value : $value;
        }

        SubjectResource::query()->whereKey($resource->id)->update($row);
        $resource->forceFill($values);
    }

    private function dispatch(int $resourceId): void
    {
        $pending = ProcessLessonVideo::dispatch($resourceId);

        // Feature tests wrap a transaction that never commits; afterCommit would
        // swallow the job. Production still waits for the ingest transaction.
        if (! app()->runningUnitTests() && DB::transactionLevel() > 0) {
            $pending->afterCommit();
        }
    }

    private function revertToFailed(SubjectResource $resource, Throwable $e): void
    {
        try {
            $this->persist($resource, [
                'hls_status' => HlsStatus::Failed,
                'hls_error' => $this->shortError($e),
            ]);
        } catch (Throwable $ignored) {
            Log::error('Failed to record HLS dispatch failure on the resource row.', [
                'resource_id' => $resource->id,
                'message' => $ignored->getMessage(),
            ]);
        }
    }

    private function logFailure(string $phase, SubjectResource $resource, Throwable $e): void
    {
        $context = [
            'phase' => $phase,
            'resource_id' => $resource->id,
            'title' => $resource->title,
            'exception' => $e::class,
            'message' => $e->getMessage(),
        ];

        if ($e instanceof QueryException) {
            $context['sqlstate'] = $e->errorInfo[0] ?? $e->getCode();
            $context['driver_code'] = $e->errorInfo[1] ?? null;
            $context['sql'] = $e->getSql();
        }

        Log::error('تعذّر طابور تحويل HLS.', $context);
    }

    private function shortError(Throwable $e): string
    {
        $message = trim($e->getMessage());
        if ($e instanceof QueryException) {
            $state = $e->errorInfo[0] ?? $e->getCode();
            $message = 'SQLSTATE '.$state.': '.$message;
        }

        return mb_substr($message, 0, 500);
    }
}
