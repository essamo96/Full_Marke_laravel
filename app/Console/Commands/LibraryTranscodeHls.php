<?php

namespace App\Console\Commands;

use App\Enums\HlsStatus;
use App\Models\SubjectResource;
use App\Services\ResourceLibrary\ResourceFileStore;
use App\Services\Video\HlsTranscodeDispatcher;
use App\Support\Library\UploadLimits;
use Illuminate\Console\Command;

/**
 * Queue two-rendition HLS transcodes for videos that still play as MP4.
 * Newest and most-watched first; ready packages are skipped unless --force.
 *
 *   php artisan library:transcode-hls --dry-run --all
 *   php artisan library:transcode-hls --id=12
 *   php artisan library:transcode-hls --subject=9 --limit=20
 */
class LibraryTranscodeHls extends Command
{
    protected $signature = 'library:transcode-hls
        {--id= : one subject_resources id}
        {--subject= : every uploaded video of this subject}
        {--all : every uploaded video}
        {--limit= : stop after this many jobs}
        {--dry-run : list what would be queued, with size and disk estimates}
        {--force : re-queue videos that are already ready, queued, or processing}';

    protected $description = 'Queue HLS transcode jobs for existing videos (newest and most watched first)';

    public function handle(ResourceFileStore $files, HlsTranscodeDispatcher $dispatcher): int
    {
        if (! $this->option('id') && ! $this->option('subject') && ! $this->option('all')) {
            $this->error('Pass --id=, --subject=, or --all.');

            return self::FAILURE;
        }

        if (! $dispatcher->enabled()) {
            $this->error('HLS transcode is disabled (VIDEO_TRANSCODE_ENABLED).');

            return self::FAILURE;
        }

        $limit = $this->option('limit') !== null && $this->option('limit') !== ''
            ? max(1, (int) $this->option('limit'))
            : null;
        $force = (bool) $this->option('force');
        $dry = (bool) $this->option('dry-run');

        $query = SubjectResource::query()
            ->where('type', 'video')
            ->whereNotNull('url')
            ->where('url', 'not like', 'http%')
            ->when($this->option('id'), fn ($q, $id) => $q->whereKey($id))
            ->when($this->option('subject'), fn ($q, $subject) => $q->where('subject_id', $subject))
            ->withCount(['accessLogs as views_count'])
            ->orderByDesc('views_count')
            ->orderByDesc('id');

        $queued = 0;
        $skipped = 0;
        $bytes = 0;
        $candidates = [];

        foreach ($query->cursor() as $resource) {
            if (! $this->eligible($resource, $files, $force)) {
                $skipped++;

                continue;
            }

            $candidates[] = $resource;
            $bytes += $this->sizeOf($resource, $files);

            if ($limit !== null && count($candidates) >= $limit) {
                break;
            }
        }

        $factor = (float) config('resource_library.video.min_free_space_factor', 2.5);
        $expected = (int) ceil($bytes * $factor);
        $free = $this->freeBytes($files);

        foreach ($candidates as $resource) {
            $size = $this->sizeOf($resource, $files);
            $label = "#{$resource->id} {$resource->title} (".UploadLimits::human($size)
                .', '.((int) $resource->views_count).' views, '.$this->statusLabel($resource).')';

            if ($dry) {
                $this->line("  would queue {$label}");
                $queued++;

                continue;
            }

            if ($dispatcher->queue($resource, $force)) {
                $this->info("  queued {$label}");
                $queued++;
            } else {
                $this->warn("  skip #{$resource->id}: not queued");
                $skipped++;
            }
        }

        $this->newLine();
        $this->info(($dry ? 'Dry run. ' : '')."{$queued} queued, {$skipped} skipped.");
        $this->line('  original bytes:  '.UploadLimits::human($bytes));
        $this->line('  expected space:  '.UploadLimits::human($expected).' ('.$factor.' × originals, kept alongside MP4)');
        $this->line('  free space:      '.($free === null ? 'unknown' : UploadLimits::human($free)));

        if ($free !== null && $expected > $free) {
            $this->warn('  ! free disk is smaller than the expected HLS footprint. Free space or raise the disk before running for real.');
        }

        return self::SUCCESS;
    }

    private function eligible(SubjectResource $resource, ResourceFileStore $files, bool $force): bool
    {
        if (! $resource->isVideo()) {
            return false;
        }

        if (! $files->exists($resource)) {
            $this->warn("  skip #{$resource->id}: file missing");

            return false;
        }

        $status = $resource->hls_status instanceof HlsStatus
            ? $resource->hls_status
            : HlsStatus::tryFrom((string) $resource->hls_status) ?? HlsStatus::None;

        if (! $force && in_array($status, [HlsStatus::Ready, HlsStatus::Queued, HlsStatus::Processing], true)) {
            return false;
        }

        return true;
    }

    private function sizeOf(SubjectResource $resource, ResourceFileStore $files): int
    {
        if ((int) $resource->size_bytes > 0) {
            return (int) $resource->size_bytes;
        }

        return (int) ($files->size((string) $resource->url) ?? 0);
    }

    private function statusLabel(SubjectResource $resource): string
    {
        $status = $resource->hls_status instanceof HlsStatus
            ? $resource->hls_status->value
            : (string) $resource->hls_status;

        return $status !== '' ? $status : HlsStatus::None->value;
    }

    private function freeBytes(ResourceFileStore $files): ?int
    {
        $free = @disk_free_space($files->disk()->path(''));

        return $free === false ? null : (int) $free;
    }
}
