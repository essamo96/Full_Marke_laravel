<?php

namespace App\Jobs;

use App\Enums\HlsStatus;
use App\Models\SubjectResource;
use App\Services\Video\FfprobeVideoInspector;
use App\Services\Video\HlsArtifactStore;
use App\Services\Video\HlsPaths;
use App\Services\Video\HlsProgressTracker;
use App\Services\Video\HlsTranscodeCommandBuilder;
use App\Services\Video\HlsTranscodeException;
use App\Services\Video\HlsTranscodeLock;
use App\Services\Video\MediaBinaries;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Transcodes an uploaded MP4 into a two-rendition encrypted HLS package
 * (low = data-saver 480p, high = original capped at 1080p) without deleting the source.
 */
class ProcessLessonVideo implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries;

    public int $timeout;

    public int $uniqueFor;

    public int $backoff = 30;

    public function __construct(public int $resourceId)
    {
        $this->tries = (int) config('resource_library.video.tries', 2);
        $this->timeout = (int) config('resource_library.video.timeout', 14400);
        $this->uniqueFor = $this->timeout;
        $this->onQueue((string) config('resource_library.video.queue', 'videos'));

        $connection = config('resource_library.video.connection');
        if (is_string($connection) && $connection !== '') {
            $this->onConnection($connection);
        }
    }

    public function uniqueId(): string
    {
        return 'hls-resource-'.$this->resourceId;
    }

    public function handle(
        HlsArtifactStore $artifacts,
        HlsTranscodeCommandBuilder $builder,
        FfprobeVideoInspector $probe,
        MediaBinaries $binaries,
    ): void {
        $resource = SubjectResource::query()->find($this->resourceId);
        if (! $resource || ! $resource->isVideo() || $resource->isExternalLink()) {
            return;
        }

        $lock = HlsTranscodeLock::fromConfig();
        if (! $lock->acquire()) {
            $this->release((int) config('resource_library.video.lock_retry_after', 30));

            return;
        }

        $uuid = $artifacts->paths()->uuidFromResource($resource);

        try {
            $this->transcode($resource, $uuid, $artifacts, $builder, $probe, $binaries);
        } catch (HlsTranscodeException $e) {
            if (! $e->retryable) {
                $resource->forceFill([
                    'hls_status' => HlsStatus::Failed,
                    'hls_error' => $e->getMessage(),
                ])->save();
                $this->fail($e);

                return;
            }

            throw $e;
        } finally {
            $lock->release();
            $artifacts->purgeTmp($uuid);
        }
    }

    public function failed(?Throwable $e): void
    {
        $resource = SubjectResource::query()->find($this->resourceId);
        if (! $resource) {
            return;
        }

        $resource->forceFill([
            'hls_status' => HlsStatus::Failed,
            'hls_error' => $this->publicError($e),
        ])->save();

        try {
            HlsArtifactStore::fromConfig()->purgeTmp(
                HlsPaths::fromConfig()->uuidFromResource($resource)
            );
        } catch (Throwable) {
            //
        }
    }

    private function transcode(
        SubjectResource $resource,
        string $uuid,
        HlsArtifactStore $artifacts,
        HlsTranscodeCommandBuilder $builder,
        FfprobeVideoInspector $probe,
        MediaBinaries $binaries,
    ): void {
        $resource->forceFill([
            'hls_status' => HlsStatus::Processing,
            'hls_progress' => 0,
            'hls_error' => null,
        ])->save();

        if (! $binaries->ffmpegExists() || ! $binaries->ffprobeExists()) {
            throw HlsTranscodeException::fatal('FFmpeg / ffprobe غير مثبت على الخادم.');
        }

        $disk = $artifacts->disk();
        if (! $resource->url || ! $disk->exists($resource->url)) {
            throw HlsTranscodeException::fatal('ملف الفيديو الأصلي غير موجود على القرص.');
        }

        $inputAbs = $artifacts->absolute($resource->url);
        $this->assertFreeSpace($inputAbs, $artifacts);

        $info = $probe->inspect($inputAbs);
        $seconds = max(0, (int) round($info->duration));
        if ($seconds > 0) {
            $resource->forceFill(['duration_seconds' => $seconds])->save();
        }

        $renditionIds = array_keys((array) config('resource_library.video.renditions', ['low' => [], 'high' => []]));
        $tmpAbs = $artifacts->prepareTmp($uuid, $renditionIds);
        $keyAbs = $artifacts->writeKey($uuid);
        $keyInfoAbs = $artifacts->writeKeyInfo($uuid, $keyAbs);

        $plan = $builder->build($info, $inputAbs, $tmpAbs, $keyInfoAbs);

        $this->runFfmpeg($plan->arguments, $info->duration, $binaries, $resource);

        $artifacts->publish($uuid);

        if (! $artifacts->outputLooksComplete($uuid)) {
            throw HlsTranscodeException::fatal('اكتمل التحويل لكن ملفات HLS غير مكتملة.');
        }

        if (! config('resource_library.video.keep_original', true)) {
            $this->deleteOriginalIfUnshared($resource, $disk);
        }

        $resource->forceFill([
            'hls_status' => HlsStatus::Ready,
            'hls_progress' => 100,
            'hls_error' => null,
            'hls_path' => $artifacts->paths()->masterPath($uuid),
            'encryption_key_path' => $artifacts->paths()->keyPath($uuid),
            'hls_renditions' => $plan->renditions,
            'hls_ready_at' => now(),
            'duration_seconds' => $seconds > 0 ? $seconds : $resource->duration_seconds,
        ])->save();
    }

    private function runFfmpeg(array $arguments, float $duration, MediaBinaries $binaries, SubjectResource $resource): void
    {
        $process = new Process(array_merge([$binaries->ffmpeg()], $arguments));
        $process->setTimeout($this->timeout);
        $process->setIdleTimeout(null);

        $step = max(1, (int) config('resource_library.video.progress_step', 5));
        $tracker = new HlsProgressTracker($duration, $step, function (int $percent) use ($resource) {
            SubjectResource::query()->whereKey($resource->id)->update(['hls_progress' => $percent]);
        });

        $stderr = '';
        $process->run(function (string $type, string $buffer) use ($tracker, &$stderr) {
            if ($type === Process::OUT) {
                $tracker->ingest($buffer);

                return;
            }

            $stderr .= $buffer;
            if (strlen($stderr) > 8000) {
                $stderr = substr($stderr, -4000);
            }
        });

        if (! $process->isSuccessful()) {
            $raw = trim($stderr) !== '' ? trim($stderr) : trim($process->getErrorOutput());
            $summary = $this->summarizeFfmpegError($raw);

            Log::error('HLS FFmpeg failed', [
                'resource_id' => $resource->id,
                'exit_code' => $process->getExitCode(),
                'summary' => $summary,
                'stderr_tail' => mb_substr($raw, -2000),
            ]);

            throw new HlsTranscodeException(
                'فشل التحويل'.($summary !== '' ? ': '.$summary : '.'),
                retryable: $this->isTransientFfmpegFailure($summary.$raw),
            );
        }
    }

    /**
     * Keep hls_error readable: encoder/open lines, not the whole FFmpeg dump.
     */
    private function summarizeFfmpegError(string $stderr): string
    {
        $lines = preg_split('/\r\n|\r|\n/', $stderr) ?: [];
        $useful = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match(
                '/error while opening encoder|incorrect parameters|error sending frames|width not divisible|height not divisible|not divisible by 2|invalid argument|could not (open|write)|no such file|cannot open|does not support|possible decoding error|generic error in an external library/i',
                $line
            )) {
                $useful[] = $line;
            }
        }

        $snippet = $useful !== []
            ? implode(' | ', array_slice($useful, -6))
            : mb_substr($stderr, -800);

        return mb_substr($snippet, 0, 1500);
    }

    private function isTransientFfmpegFailure(string $text): bool
    {
        if (preg_match('/error while opening encoder|incorrect parameters such as bit_rate, rate, width or height|not divisible by 2|does not support/i', $text)) {
            return false;
        }

        return true;
    }

    private function assertFreeSpace(string $inputAbs, HlsArtifactStore $artifacts): void
    {
        $size = is_file($inputAbs) ? filesize($inputAbs) : 0;
        if ($size <= 0) {
            throw HlsTranscodeException::fatal('لا يمكن قراءة حجم ملف الفيديو الأصلي.');
        }

        $root = $artifacts->absolute('');
        $free = @disk_free_space($root);
        $factor = (float) config('resource_library.video.min_free_space_factor', 2.5);
        $needed = $size * $factor;

        if ($free !== false && $free < $needed) {
            throw HlsTranscodeException::fatal(
                'مساحة القرص غير كافية لتحويل الفيديو (يلزم '.self::human($needed).' متاحة).'
            );
        }
    }

    private function deleteOriginalIfUnshared(SubjectResource $resource, Filesystem $disk): void
    {
        if (! $resource->url) {
            return;
        }

        $others = SubjectResource::withTrashed()
            ->where('url', $resource->url)
            ->whereKeyNot($resource->id)
            ->exists();

        if ($others) {
            return;
        }

        $disk->delete($resource->url);
    }

    private function publicError(?Throwable $e): string
    {
        if ($e instanceof HlsTranscodeException) {
            return mb_substr($e->getMessage(), 0, 2000);
        }

        $message = $e?->getMessage() ?: 'فشل تحويل الفيديو.';

        Log::error('ProcessLessonVideo failed', [
            'resource_id' => $this->resourceId,
            'error' => $message,
        ]);

        return mb_substr($message, 0, 2000);
    }

    private static function human(float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 1).' '.$units[$i];
    }
}
