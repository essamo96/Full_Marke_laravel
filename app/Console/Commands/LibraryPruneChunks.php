<?php

namespace App\Console\Commands;

use App\Support\Library\ChunkUploads;
use App\Support\Library\UploadLimits;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Parts of chunked uploads that were never finished (closed tab, lost connection, cancelled form)
 * stay on the chunk disk. Anything older than `--hours` is deleted, with the empty directories the
 * sharded layout leaves behind - also the ones a successful merge leaves.
 *
 * Scheduled hourly; the upload endpoint also runs it at most once an hour (ChunkUploads::pruneOccasionally)
 * so it keeps working where cron is not set up.
 */
class LibraryPruneChunks extends Command
{
    protected $signature = 'library:prune-chunks {--hours= : parts older than this (default: resource_library.upload.stale_chunk_hours)} {--dry-run : only count what would be deleted}';

    protected $description = 'Delete stale parts of unfinished chunked uploads and empty chunk directories';

    public function handle(): int
    {
        $hours = $this->option('hours') !== null ? max(1, (int) $this->option('hours')) : ChunkUploads::staleHours();
        $dryRun = (bool) $this->option('dry-run');

        $result = ChunkUploads::prune($hours, $dryRun);

        $this->info(sprintf(
            '%s %d part file(s) (%s) older than %dh and %d empty director%s.',
            $dryRun ? 'Would delete' : 'Deleted',
            $result['files'],
            UploadLimits::human($result['bytes']),
            $hours,
            $result['directories'],
            $result['directories'] === 1 ? 'y' : 'ies',
        ));

        if (! $dryRun && ($result['files'] > 0 || $result['directories'] > 0)) {
            Log::info('library.upload.chunks-pruned', $result + ['via' => 'command', 'hours' => $hours]);
        }

        return self::SUCCESS;
    }
}
