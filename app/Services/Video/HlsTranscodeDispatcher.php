<?php

namespace App\Services\Video;

use App\Enums\HlsStatus;
use App\Jobs\ProcessLessonVideo;
use App\Models\SubjectResource;
use Illuminate\Support\Facades\DB;

/**
 * Queue a two-rendition HLS transcode after a video is ingested. processing_status
 * stays `ready` so students keep the original MP4 until hls_status becomes ready.
 */
final class HlsTranscodeDispatcher
{
    public function enabled(): bool
    {
        return (bool) config('resource_library.video.enabled', true);
    }

    public function queue(SubjectResource $resource, bool $force = false): bool
    {
        if (! $this->shouldQueue($resource)) {
            return false;
        }

        $status = $resource->hls_status instanceof HlsStatus
            ? $resource->hls_status
            : HlsStatus::tryFrom((string) $resource->hls_status) ?? HlsStatus::None;

        if (! $force && in_array($status, [HlsStatus::Ready, HlsStatus::Queued, HlsStatus::Processing], true)) {
            return false;
        }

        $resource->forceFill([
            'hls_status' => HlsStatus::Queued,
            'hls_progress' => 0,
            'hls_error' => null,
        ])->save();

        $this->dispatch($resource->id);

        return true;
    }

    /**
     * File replaced or relinked: drop HLS columns so start() keeps serving MP4,
     * then transcode the new bytes.
     */
    public function queueReplacement(SubjectResource $resource): void
    {
        if (! $resource->isVideo()) {
            return;
        }

        $resource->forceFill([
            'hls_status' => $this->enabled() ? HlsStatus::Queued : HlsStatus::None,
            'hls_progress' => 0,
            'hls_error' => null,
            'hls_path' => null,
            'encryption_key_path' => null,
            'hls_renditions' => null,
            'hls_ready_at' => null,
        ])->save();

        if (! $this->enabled()) {
            return;
        }

        $this->dispatch($resource->id);
    }

    private function shouldQueue(SubjectResource $resource): bool
    {
        return $this->enabled() && $resource->isVideo();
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
}
