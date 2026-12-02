<?php

namespace App\Console\Commands;

use App\Models\SubjectResource;
use App\Services\ResourceLibrary\ResourceFileStore;
use App\Services\Video\Mp4Faststart;
use App\Support\Library\UploadLimits;
use Illuminate\Console\Command;
use Throwable;

/**
 * Move the MP4 `moov` atom to the front of uploaded videos so the current
 * progressive stream can start before HLS is ready. Copy-only: same quality.
 *
 *   php artisan library:faststart --dry-run --all
 *   php artisan library:faststart --id=12
 */
class LibraryFaststart extends Command
{
    protected $signature = 'library:faststart
        {--id= : one subject_resources id}
        {--all : every uploaded MP4}
        {--dry-run : list files that still need moov at the front}';

    protected $description = 'Remux uploaded MP4s with faststart (copy, no re-encode) so playback can start immediately';

    public function handle(ResourceFileStore $files, Mp4Faststart $faststart): int
    {
        if (! $this->option('id') && ! $this->option('all')) {
            $this->error('Pass --id= or --all.');

            return self::FAILURE;
        }

        $query = SubjectResource::query()
            ->where('type', 'video')
            ->whereNotNull('url')
            ->where('url', 'not like', 'http%')
            ->when($this->option('id'), fn ($q, $id) => $q->whereKey($id));

        $dry = (bool) $this->option('dry-run');
        $rewritten = 0;
        $skipped = 0;
        $failed = 0;
        $bytes = 0;

        foreach ($query->cursor() as $resource) {
            if (! $files->exists($resource)) {
                $this->warn("  skip #{$resource->id}: file missing");
                $skipped++;

                continue;
            }

            $absolute = $files->disk()->path($resource->url);
            if (! str_ends_with(strtolower($absolute), '.mp4') && ! str_ends_with(strtolower($absolute), '.m4v')) {
                $skipped++;

                continue;
            }

            if (! $faststart->needsRewrite($absolute)) {
                $skipped++;

                continue;
            }

            $size = (int) filesize($absolute);
            $label = "#{$resource->id} {$resource->title} (".UploadLimits::human($size).')';

            if ($dry) {
                $this->line("  would rewrite {$label}");
                $rewritten++;
                $bytes += $size;

                continue;
            }

            try {
                $faststart->rewrite($absolute);
                $resource->forceFill([
                    'size_bytes' => $files->size($resource->url),
                    'content_hash' => $files->fingerprint($resource->url),
                ])->save();
                $this->info("  rewritten {$label}");
                $rewritten++;
                $bytes += (int) $resource->size_bytes;
            } catch (Throwable $e) {
                $this->error("  fail #{$resource->id}: {$e->getMessage()}");
                $failed++;
            }
        }

        $this->newLine();
        $this->info(($dry ? 'Dry run. ' : '')."{$rewritten} rewritten, {$skipped} skipped, {$failed} failed, ".UploadLimits::human($bytes).'.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
