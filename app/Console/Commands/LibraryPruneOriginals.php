<?php

namespace App\Console\Commands;

use App\Enums\HlsStatus;
use App\Models\SubjectResource;
use App\Services\Video\HlsArtifactStore;
use App\Support\Library\UploadLimits;
use Illuminate\Console\Command;

/**
 * Delete the original MP4 after HLS has been verified ready. Never runs from the
 * transcode job (keep_original defaults true); this is the explicit later step.
 *
 *   php artisan library:prune-originals --dry-run --all
 *   php artisan library:prune-originals --id=12
 */
class LibraryPruneOriginals extends Command
{
    protected $signature = 'library:prune-originals
        {--id= : one subject_resources id}
        {--all : every video whose HLS package is ready}
        {--dry-run : list what would be deleted}';

    protected $description = 'Delete original MP4 files after their HLS package is ready and complete';

    public function handle(HlsArtifactStore $artifacts): int
    {
        if (! $this->option('id') && ! $this->option('all')) {
            $this->error('Pass --id= or --all.');

            return self::FAILURE;
        }

        $query = SubjectResource::query()
            ->where('type', 'video')
            ->where('hls_status', HlsStatus::Ready->value)
            ->where(function ($q) {
                $q->where('storage_mode', SubjectResource::STORAGE_ENCRYPTED)
                    ->orWhereNull('storage_mode');
            })
            ->whereNotNull('url')
            ->where('url', 'not like', 'http%')
            ->when($this->option('id'), fn ($q, $id) => $q->whereKey($id));

        $rows = $query->get();
        $dry = (bool) $this->option('dry-run');
        $deleted = 0;
        $skipped = 0;
        $bytes = 0;

        foreach ($rows as $resource) {
            if ($resource->keepsOriginalForChat()) {
                $this->line("  skip #{$resource->id}: MP4 kept for chat delivery");
                $skipped++;

                continue;
            }

            $uuid = $artifacts->paths()->uuidFromResource($resource);
            if (! $artifacts->outputLooksComplete($uuid)) {
                $this->warn("  skip #{$resource->id} {$resource->title}: HLS package incomplete");
                $skipped++;

                continue;
            }

            if (! $resource->url || ! $artifacts->disk()->exists($resource->url)) {
                $this->line("  skip #{$resource->id}: original already gone");
                $skipped++;

                continue;
            }

            $shared = SubjectResource::withTrashed()
                ->where('url', $resource->url)
                ->whereKeyNot($resource->id)
                ->exists();

            if ($shared) {
                $this->warn("  skip #{$resource->id}: original is still referenced by another row");
                $skipped++;

                continue;
            }

            $size = (int) $artifacts->disk()->size($resource->url);
            $bytes += $size;
            $label = "#{$resource->id} {$resource->title} (".UploadLimits::human($size).')';

            if ($dry) {
                $this->line("  would delete {$label}");

                continue;
            }

            $artifacts->disk()->delete($resource->url);
            $this->info("  deleted {$label}");
            $deleted++;
        }

        $this->newLine();
        $this->info(($dry ? 'Dry run. ' : '')."{$deleted} deleted, {$skipped} skipped, ".UploadLimits::human($bytes).' original bytes.');

        return self::SUCCESS;
    }
}
