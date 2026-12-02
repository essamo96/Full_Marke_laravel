<?php

namespace App\Console\Commands;

use App\Services\ResourceLibrary\IncomingUploads;
use App\Services\ResourceLibrary\ResourceFileStore;
use App\Services\Video\FfmpegErrorClassifier;
use App\Services\Video\HlsArtifactStore;
use App\Services\Video\HlsTranscodeCommandBuilder;
use App\Services\Video\MediaBinaries;
use App\Support\Library\UploadLimits;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Checks that this server can take what the resource library asks of it: chunk size vs the PHP
 * request limits, time limits for merging a big video, the storage directories, free disk space,
 * parked uploads and whether the scheduler (daily incoming/ cleanup) actually runs.
 *
 *   php artisan library:doctor
 *
 * Note: the CLI may read another php.ini than the web server. The values shown are the CLI ones;
 * the page itself always uses the web server's limits (UploadLimits is evaluated per request).
 */
class LibraryDoctor extends Command
{
    protected $signature = 'library:doctor
        {--encode-test : run a 2s lavfi encode with production encoder settings}';

    protected $description = 'Check the server settings the resource library depends on (uploads, storage, FFmpeg, videos worker, scheduler)';

    private int $errors = 0;

    private int $warnings = 0;

    public function handle(ResourceFileStore $files, IncomingUploads $uploads, MediaBinaries $binaries): int
    {
        $this->info('Resource library — server check ('.php_ini_loaded_file().')');

        $this->uploads();
        $this->storage($files, $uploads);
        $this->video($files, $binaries);
        if ($this->option('encode-test')) {
            $this->encodeTest($binaries);
        }
        $this->webauthn();
        $this->scheduler();

        $this->newLine();
        $summary = "{$this->errors} error(s), {$this->warnings} warning(s).";
        $this->errors ? $this->error($summary) : $this->info($summary);

        return $this->errors ? self::FAILURE : self::SUCCESS;
    }

    private function uploads(): void
    {
        $this->section('Chunked uploads');

        $configured = (int) config('resource_library.upload.chunk_bytes');
        $chunk = UploadLimits::chunkBytes();
        $uploadMax = UploadLimits::iniBytes('upload_max_filesize');
        $postMax = UploadLimits::iniBytes('post_max_size');

        $this->row('upload_max_filesize', UploadLimits::human($uploadMax));
        $this->row('post_max_size', UploadLimits::human($postMax));
        $this->row('configured chunk', UploadLimits::human($configured));
        $this->row('chunk used by the browser', UploadLimits::human($chunk));
        $this->row('largest file accepted', UploadLimits::human(UploadLimits::maxFileBytes()));

        if ($uploadMax && $postMax && $postMax < $uploadMax) {
            $this->warn('  ! post_max_size is smaller than upload_max_filesize: raise post_max_size to at least upload_max_filesize + 1M.');
            $this->warnings++;
        }
        if ($chunk < $configured) {
            $this->warn('  ! PHP limits force smaller chunks than configured (more requests per video). Raise upload_max_filesize/post_max_size to at least '
                .UploadLimits::human($configured + UploadLimits::MARGIN_BYTES).' for full speed.');
            $this->warnings++;
        }
        $this->line('  · the web server must accept a body of '.UploadLimits::human($chunk + UploadLimits::MARGIN_BYTES).' (nginx: client_max_body_size 16M or more).');

        $execution = (int) ini_get('max_execution_time');
        $input = (int) ini_get('max_input_time');
        $this->row('max_execution_time', $execution === 0 ? 'unlimited' : $execution.'s');
        $this->row('max_input_time', $input <= 0 ? 'unlimited' : $input.'s');
        if ($execution > 0 && $execution < 120) {
            $this->warn('  ! max_execution_time < 120s: merging the last chunk of a multi-GB video may time out (300 recommended).');
            $this->warnings++;
        }
        if ($input > 0 && $input < 120) {
            $this->warn('  ! max_input_time < 120s: one chunk on a slow connection may be cut off.');
            $this->warnings++;
        }

        $this->row('session lifetime', config('session.lifetime').' min (kept alive every '.UploadLimits::forClient()['keepalive_seconds'].'s while uploading)');
    }

    private function storage(ResourceFileStore $files, IncomingUploads $uploads): void
    {
        $this->section('Storage (disk "'.config('resource_library.disk').'")');

        $disk = $files->disk();
        foreach ([config('resource_library.directory'), $uploads->directory()] as $directory) {
            $path = $disk->path($directory);
            if (! is_dir($path)) {
                @mkdir($path, 0775, true);
            }

            if (is_dir($path) && is_writable($path)) {
                $this->row($directory.'/', 'writable  '.$path);
            } else {
                $this->error("  ✗ {$directory}/ is not writable: {$path}");
                $this->errors++;
            }
        }

        $chunks = storage_path('app/'.trim((string) config('chunk-upload.storage.chunks', 'chunks'), '/'));
        $this->row('chunk parts', is_dir($chunks) ? $chunks : $chunks.' (created on first upload)');

        $free = @disk_free_space($disk->path(''));
        if ($free !== false) {
            $this->row('free space', UploadLimits::human((int) $free));
            // a finished upload exists twice for a moment: the parts and the merged file
            $needed = 2 * UploadLimits::maxFileBytes();
            if ($free < $needed) {
                $this->warn('  ! less free space than two of the largest accepted video ('.UploadLimits::human($needed).').');
                $this->warnings++;
            }
        }

        $orphans = $uploads->orphanPaths();
        $bytes = $orphans->sum(fn ($path) => (int) $disk->size($path));
        $this->row('parked uploads (incoming/)', $orphans->count().' file(s), '.UploadLimits::human((int) $bytes)
            .' — kept '.config('resource_library.upload.orphan_grace_hours').'h, then deleted');
    }

    private function video(ResourceFileStore $files, MediaBinaries $binaries): void
    {
        $this->section('Video / HLS');

        $enabled = (bool) config('resource_library.video.enabled', true);
        $this->row('transcode', $enabled ? 'enabled' : 'disabled (VIDEO_TRANSCODE_ENABLED)');

        foreach (['ffmpeg' => $binaries->ffmpeg(), 'ffprobe' => $binaries->ffprobe()] as $name => $binary) {
            $version = $binaries->versionLine($binary);
            if ($version) {
                $this->row($name, $version);

                continue;
            }

            $message = "{$name} not found ({$binary})";
            if ($enabled) {
                $this->error('  ✗ '.$message);
                $this->errors++;
            } else {
                $this->warn('  ! '.$message);
                $this->warnings++;
            }
        }

        $disk = $files->disk();
        foreach ([
            (string) config('resource_library.video.hls.keys_directory', 'keys'),
            (string) config('resource_library.video.hls.tmp_directory', 'tmp'),
        ] as $directory) {
            $path = $disk->path($directory);
            if (! is_dir($path)) {
                @mkdir($path, 0775, true);
            }
            if (is_dir($path) && is_writable($path)) {
                $this->row($directory.'/', 'writable  '.$path);
            } else {
                $this->error("  ✗ {$directory}/ is not writable: {$path}");
                $this->errors++;
            }
        }

        $queue = (string) config('resource_library.video.queue', 'videos');
        $connection = (string) (config('resource_library.video.connection') ?: config('queue.default'));
        $timeout = (int) config('resource_library.video.timeout', 14400);
        $this->row('queue', $connection.' / '.$queue);
        $this->row('job timeout', $timeout.'s (worker --timeout should be ≥ this)');

        try {
            $pending = DB::table('jobs')->where('queue', $queue)->whereNull('reserved_at')->count();
            $working = DB::table('jobs')->where('queue', $queue)->whereNotNull('reserved_at')->count();
            $this->row('videos jobs', $working.' running, '.$pending.' waiting');
            if ($enabled && $pending > 0 && $working === 0) {
                $this->warn('  ! videos queue has waiting jobs and none reserved. Start one worker:');
                $this->line("    php artisan queue:work {$connection} --queue={$queue} --timeout=".($timeout + 100).' --tries=2');
                $this->warnings++;
            }
        } catch (Throwable $e) {
            $this->warn('  ! could not read the jobs table: '.$e->getMessage());
            $this->warnings++;
        }

        $free = @disk_free_space($disk->path(''));
        if ($free !== false) {
            $this->row('HLS disk free', UploadLimits::human((int) $free));
        }

        $encoder = (array) config('resource_library.video.encoder', []);
        $this->row('encoder mode', (string) ($encoder['mode'] ?? 'sequential'));
        $this->row('encoder preset', (string) ($encoder['preset'] ?? 'medium'));
        $this->row('encoder threads', (string) ($encoder['threads'] ?? 2));
    }

    private function encodeTest(MediaBinaries $binaries): void
    {
        $this->section('Encode test (2s lavfi, production settings)');
        $this->hostLimits();
        $this->row('ffmpeg path', $binaries->ffmpeg() !== '' ? $binaries->ffmpeg() : '(empty — set FFMPEG_PATH)');
        $this->row('ffprobe path', $binaries->ffprobe() !== '' ? $binaries->ffprobe() : '(empty — set FFPROBE_PATH)');
        $this->row('ffmpeg version', $binaries->ffmpegVersion() ?? 'unavailable');

        try {
            $binaries->assertAvailable();
        } catch (Throwable $e) {
            $this->error('  ✗ '.$e->getMessage());
            $this->errors++;

            return;
        }

        $uuid = 'doctor-'.bin2hex(random_bytes(4));
        $artifacts = HlsArtifactStore::fromConfig();
        $builder = new HlsTranscodeCommandBuilder;
        $classifier = new FfmpegErrorClassifier;
        $ids = array_keys((array) config('resource_library.video.renditions', ['low' => [], 'high' => []]));
        $tmpAbs = $artifacts->prepareTmp($uuid, $ids);
        $keyAbs = $artifacts->writeKey($uuid);
        $keyInfoAbs = $artifacts->writeKeyInfo($uuid, $keyAbs);

        try {
            $plan = $builder->buildLavfiTest($tmpAbs, $keyInfoAbs, 2);
            foreach ($plan->steps as $step) {
                $started = microtime(true);
                $argv = $binaries->processArgv($step->arguments);
                $process = new Process($argv);
                $process->setTimeout(120);
                $process->run();
                $elapsed = round(microtime(true) - $started, 2);
                $stderr = trim($process->getErrorOutput());
                if ($process->isSuccessful()) {
                    $this->row($step->id, "ok  {$elapsed}s");

                    continue;
                }

                $this->errors++;
                $this->error("  ✗ {$step->id} failed ({$elapsed}s, exit {$process->getExitCode()}): ".$classifier->headline($stderr));
                $this->line('    command: '.implode(' ', array_map(
                    fn (string $a) => preg_match('/[\s]/', $a) ? escapeshellarg($a) : $a,
                    $argv
                )));
                $x264 = $classifier->x264Errors($stderr);
                foreach ($x264 !== [] ? $x264 : $this->stderrTail($stderr, 20) as $line) {
                    $this->line('    '.$line);
                }
            }
        } catch (Throwable $e) {
            $this->error('  ✗ encode-test: '.$e->getMessage());
            $this->errors++;
        } finally {
            $artifacts->purgeTmp($uuid);
            $artifacts->purgePublished($uuid);
        }
    }

    /**
     * @return list<string>
     */
    private function stderrTail(string $stderr, int $maxLines = 20): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $stderr) ?: []), fn ($l) => $l !== ''));

        return array_slice($lines, -$maxLines);
    }

    private function hostLimits(): void
    {
        $nproc = $this->shellText(['nproc']) ?? $this->shellText(['sysctl', '-n', 'hw.ncpu']);
        $this->row('nproc', $nproc ?? 'unknown');
        $this->row('ulimit -u', $this->shellText(['bash', '-lc', 'ulimit -u']) ?? 'unknown');
        $this->row('memory_limit', (string) ini_get('memory_limit'));
        $this->row('disable_functions', (string) (ini_get('disable_functions') ?: '(none)'));
    }

    /**
     * @param  list<string>  $argv
     */
    private function shellText(array $argv): ?string
    {
        try {
            $process = new Process($argv);
            $process->setTimeout(5);
            $process->run();
            if (! $process->isSuccessful()) {
                return null;
            }
            $line = trim($process->getOutput());

            return $line !== '' ? $line : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function webauthn(): void
    {
        $this->section('WebAuthn');

        $appUrl = (string) config('app.url');
        $rpId = (string) config('passkeys.relying_party_id');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME);
        $host = parse_url($appUrl, PHP_URL_HOST) ?: '';

        $this->row('APP_URL', $appUrl !== '' ? $appUrl : '(empty)');
        $this->row('WEBAUTHN_ID / rp_id', $rpId !== '' ? $rpId : '(empty)');

        if ($scheme !== 'https' && ! in_array($host, ['localhost', '127.0.0.1'], true)) {
            $this->line('  ! APP_URL is not https. Browsers refuse WebAuthn on plain http except localhost.');
            $this->warnings++;
        }
        if ($rpId === '') {
            $this->line('  ! Set WEBAUTHN_ID to the site host (e.g. academy.example.com).');
            $this->warnings++;
        } elseif ($host !== '' && $host !== $rpId && ! str_ends_with($host, '.'.$rpId)) {
            $this->line("  ! APP_URL host ({$host}) does not match rp_id ({$rpId}). Passkeys will fail.");
            $this->warnings++;
        }
    }

    private function scheduler(): void
    {
        $this->section('Scheduler');

        $last = Cache::get(LibraryCleanupIncoming::LAST_RUN_KEY);
        if ($last && Carbon::parse($last)->greaterThan(now()->subHours(48))) {
            $this->row('library:cleanup-incoming', 'last ran '.Carbon::parse($last)->diffForHumans());

            return;
        }

        $this->warn('  ! library:cleanup-incoming has not run in the last 48h'.($last ? ' (last: '.$last.')' : '').'.');
        $this->line('    The scheduler must be triggered every minute:');
        $this->line('      Linux cron:      * * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1');
        $this->line('      Windows:         schtasks /create /sc minute /tn "laravel-schedule" /tr "php '.base_path('artisan').' schedule:run"');
        $this->warnings++;
    }

    private function section(string $title): void
    {
        $this->newLine();
        $this->line("<comment>{$title}</comment>");
    }

    private function row(string $label, string $value): void
    {
        $this->line('  ✓ '.str_pad($label, 28).$value);
    }
}
