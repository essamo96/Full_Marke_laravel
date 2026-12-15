<?php

namespace App\Console\Commands;

use App\Enums\HlsStatus;
use App\Jobs\ProcessLessonVideo;
use App\Models\SubjectResource;
use App\Services\ResourceLibrary\ResourceFileStore;
use App\Services\Video\HlsArtifactStore;
use App\Services\Video\HlsTranscodeDispatcher;
use App\Support\Library\UploadLimits;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Queue HLS transcodes for videos that still play as MP4, or backfill the
 * weak-internet 360p "saver" rendition on older ready packages.
 * Newest and most-watched first; ready packages are skipped unless --force
 * or --missing-saver.
 *
 *   php artisan library:transcode-hls --dry-run --all
 *   php artisan library:transcode-hls --id=12
 *   php artisan library:transcode-hls --subject=9 --limit=20
 *   php artisan library:transcode-hls --all --missing-saver --limit=5 --dry-run
 */
class LibraryTranscodeHls extends Command
{
    protected $signature = 'library:transcode-hls
        {--id= : one subject_resources id}
        {--subject= : every uploaded video of this subject}
        {--all : every uploaded video}
        {--limit= : stop after this many jobs}
        {--dry-run : list what would be queued, with size and disk estimates}
        {--force : re-queue videos that are already ready, queued, or processing}
        {--missing-saver : re-queue ready HLS packages that lack the 360p saver rendition}
        {--sync : encode --id= in this process (no queue), print progress}';

    protected $description = 'Queue HLS transcode jobs for existing videos (newest and most watched first)';

    public function handle(ResourceFileStore $files, HlsTranscodeDispatcher $dispatcher): int
    {
        if (! $this->option('id') && ! $this->option('subject') && ! $this->option('all')) {
            $this->error('Pass --id=, --subject=, or --all.');

            return self::FAILURE;
        }

        if ($this->option('sync') && ! $this->option('id')) {
            $this->error('--sync requires --id=.');

            return self::FAILURE;
        }

        if (! $dispatcher->enabled()) {
            $this->error('HLS transcode is disabled (VIDEO_TRANSCODE_ENABLED).');

            return self::FAILURE;
        }

        if ($schemaError = $this->schemaError()) {
            $this->error($schemaError);

            return self::FAILURE;
        }

        $limit = $this->option('limit') !== null && $this->option('limit') !== ''
            ? max(1, (int) $this->option('limit'))
            : null;
        $force = (bool) $this->option('force');
        $missingSaver = (bool) $this->option('missing-saver');
        $dry = (bool) $this->option('dry-run');
        // Missing-saver backfill must re-queue already-ready packages.
        $forceQueue = $force || $missingSaver;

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
        $failed = 0;
        $bytes = 0;
        $candidates = [];

        // Chunked each() — never Eloquent cursor(). Breaking a MySQL cursor leaves
        // an open statement on the connection; the next UPDATE then dies with SQLSTATE HY000/2014.
        $query->each(function (SubjectResource $resource) use (&$candidates, &$skipped, &$bytes, $files, $force, $missingSaver, $limit) {
            if ($limit !== null && count($candidates) >= $limit) {
                return false;
            }

            if (! $this->eligible($resource, $files, $force, $missingSaver)) {
                $skipped++;

                return true;
            }

            $candidates[] = $resource;
            $bytes += $this->sizeOf($resource, $files);

            return true;
        }, 100);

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

            try {
                if ($this->option('sync')) {
                    $this->info("  encoding {$label} in this process…");
                    $job = new ProcessLessonVideo((int) $resource->id);
                    app()->call([$job, 'handle']);
                    fwrite(STDERR, PHP_EOL);
                    $fresh = $resource->fresh();
                    $status = $fresh?->hls_status instanceof HlsStatus
                        ? $fresh->hls_status->value
                        : (string) $fresh?->hls_status;
                    if ($status === HlsStatus::Ready->value) {
                        $this->info("  ready #{$resource->id}");
                        $queued++;
                    } else {
                        $failed++;
                        $this->error("  fail #{$resource->id}: {$status} ".$fresh?->hls_error);
                    }

                    continue;
                }

                $ok = $dispatcher->queue($resource, $forceQueue);
            } catch (Throwable $e) {
                $failed++;
                $this->error("  fail #{$resource->id}: ".$e->getMessage());

                continue;
            }

            if ($ok) {
                $this->info("  queued {$label}");
                $queued++;
            } else {
                $failed++;
                $this->error("  fail #{$resource->id}: could not update HLS status or push the job onto the videos queue. See storage/logs/laravel.log");
            }
        }

        $this->newLine();
        $this->info(($dry ? 'Dry run. ' : '')."{$queued} queued, {$skipped} skipped, {$failed} failed.");
        $this->line('  original bytes:  '.UploadLimits::human($bytes));
        $this->line('  expected space:  '.UploadLimits::human($expected).' ('.$factor.' × originals, kept alongside MP4)');
        $this->line('  free space:      '.($free === null ? 'unknown' : UploadLimits::human($free)));

        if ($free !== null && $expected > $free) {
            $this->warn('  ! free disk is smaller than the expected HLS footprint. Free space or raise the disk before running for real.');
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function schemaError(): ?string
    {
        if (! Schema::hasColumn('subject_resources', 'hls_status')) {
            return 'Column hls_status is missing on subject_resources. Run: php artisan migrate';
        }

        $connection = (string) (config('resource_library.video.connection') ?: config('queue.default'));
        $driver = (string) config('queue.connections.'.$connection.'.driver');
        $table = (string) config('queue.connections.'.$connection.'.table', 'jobs');

        if ($driver === 'database' && $table !== '' && ! Schema::hasTable($table)) {
            return "Queue table {$table} is missing. Run: php artisan migrate";
        }

        return null;
    }

    private function eligible(SubjectResource $resource, ResourceFileStore $files, bool $force, bool $missingSaver = false): bool
    {
        if (! $resource->isVideo()) {
            return false;
        }

        if ($resource->storageMode() === SubjectResource::STORAGE_MP4) {
            $this->warn("  skip #{$resource->id}: stored as MP4 (no HLS)");

            return false;
        }

        if (! $files->exists($resource)) {
            $this->warn("  skip #{$resource->id}: file missing");

            return false;
        }

        $status = $resource->hls_status instanceof HlsStatus
            ? $resource->hls_status
            : HlsStatus::tryFrom((string) $resource->hls_status) ?? HlsStatus::None;

        if ($missingSaver) {
            if ($status !== HlsStatus::Ready || ! $resource->hasHls()) {
                return false;
            }

            $store = app(HlsArtifactStore::class);
            $uuid = $store->paths()->uuidFromResource($resource);
            $published = $store->publishedRenditions($uuid);
            if (in_array('saver', $published, true)) {
                return false;
            }

            return true;
        }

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
