<?php

namespace App\Jobs;

use App\Enums\HlsStatus;
use App\Models\SubjectResource;
use App\Services\Video\FfmpegErrorClassifier;
use App\Services\Video\FfprobeVideoInspector;
use App\Services\Video\HlsArtifactStore;
use App\Services\Video\HlsEncodeStep;
use App\Services\Video\HlsFfmpegPlan;
use App\Services\Video\HlsMasterPlaylistWriter;
use App\Services\Video\HlsPaths;
use App\Services\Video\HlsProgressTracker;
use App\Services\Video\HlsTranscodeCommandBuilder;
use App\Services\Video\HlsTranscodeException;
use App\Services\Video\HlsTranscodeLock;
use App\Services\Video\MediaBinaries;
use App\Services\Video\Mp4Faststart;
use App\Services\Video\VideoProbe;
use App\Support\Library\VideoUploadRules;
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
        FfmpegErrorClassifier $classifier,
        HlsMasterPlaylistWriter $masterWriter,
    ): void {
        $resource = SubjectResource::query()->find($this->resourceId);
        if (! $resource || ! $resource->isVideo() || $resource->isExternalLink() || $resource->storageMode() === SubjectResource::STORAGE_MP4) {
            return;
        }

        if (! VideoUploadRules::allowsEncryptedQueue($resource)) {
            $resource->forceFill([
                'hls_status' => HlsStatus::Failed,
                'hls_error' => 'حجم أو صيغة الملف خارج حد التحويل المشفر.',
            ])->save();

            return;
        }

        $lock = HlsTranscodeLock::fromConfig();
        if (! $lock->acquire()) {
            $this->release((int) config('resource_library.video.lock_retry_after', 30));

            return;
        }

        $uuid = $artifacts->paths()->uuidFromResource($resource);

        try {
            $this->transcode($resource, $uuid, $artifacts, $builder, $probe, $binaries, $classifier, $masterWriter);
        } catch (HlsTranscodeException $e) {
            $resource->refresh();
            if (! $e->retryable) {
                if ($resource->hasHls()) {
                    $resource->forceFill([
                        'hls_error' => $e->getMessage(),
                    ])->save();
                } else {
                    $resource->forceFill([
                        'hls_status' => HlsStatus::Failed,
                        'hls_error' => $e->getMessage(),
                    ])->save();
                }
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

        if ($resource->hasHls()) {
            $resource->forceFill([
                'hls_error' => $this->publicError($e),
            ])->save();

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
        FfmpegErrorClassifier $classifier,
        HlsMasterPlaylistWriter $masterWriter,
    ): void {
        $alreadyPlayable = $resource->hasHls();
        $resource->forceFill([
            'hls_status' => $alreadyPlayable ? HlsStatus::Ready : HlsStatus::Processing,
            'hls_progress' => $alreadyPlayable ? max(50, (int) $resource->hls_progress) : 0,
            'hls_error' => null,
        ])->save();

        $binaries->assertAvailable();

        $disk = $artifacts->disk();
        if (! $resource->url || ! $disk->exists($resource->url)) {
            throw HlsTranscodeException::fatal('ملف الفيديو الأصلي غير موجود على القرص.');
        }

        $inputAbs = $artifacts->absolute($resource->url);
        $this->assertFreeSpace($inputAbs, $artifacts);

        // Make the MP4 fallback fast-startable right away (stream copy, ~1-3s)
        // so students watching while HLS encodes do not download the whole file first.
        $this->ensureMp4Faststart($inputAbs, $binaries, $resource);

        $info = $probe->inspect($inputAbs);
        $seconds = max(0, (int) round($info->duration));
        if ($seconds > 0) {
            $resource->forceFill(['duration_seconds' => $seconds])->save();
        }

        $renditionIds = array_keys((array) config('resource_library.video.renditions', ['low' => [], 'high' => []]));
        $tmpAbs = $artifacts->prepareTmp($uuid, $renditionIds);
        $keyAbs = $artifacts->writeKey($uuid);
        $keyInfoAbs = $artifacts->writeKeyInfo($uuid, $keyAbs);

        $plan = $this->encodeWithOptionalLightRetry(
            $builder->build($info, $inputAbs, $tmpAbs, $keyInfoAbs),
            $builder,
            $info,
            $inputAbs,
            $keyAbs,
            $artifacts,
            $uuid,
            $renditionIds,
            $binaries,
            $resource,
            $classifier,
            $masterWriter,
            $seconds,
        );

        if (! config('resource_library.video.keep_original', true)) {
            $this->deleteOriginalIfUnshared($resource, $disk);
        }

        $published = $artifacts->publishedRenditions($uuid);
        if ($published === [] || ! $artifacts->outputLooksPlayable($uuid, $published)) {
            throw HlsTranscodeException::fatal('اكتمل التحويل لكن ملفات HLS غير مكتملة.');
        }

        $expected = array_keys($plan->renditions);
        $this->markPlayable(
            $resource,
            $artifacts,
            $uuid,
            $plan,
            $published,
            $seconds,
            complete: count(array_intersect($published, $expected)) >= count($expected),
        );
    }

    /**
     * @param  list<string|int>  $renditionIds
     */
    private function encodeWithOptionalLightRetry(
        HlsFfmpegPlan $plan,
        HlsTranscodeCommandBuilder $builder,
        VideoProbe $info,
        string $inputAbs,
        string $keyAbs,
        HlsArtifactStore $artifacts,
        string $uuid,
        array $renditionIds,
        MediaBinaries $binaries,
        SubjectResource $resource,
        FfmpegErrorClassifier $classifier,
        HlsMasterPlaylistWriter $masterWriter,
        int $seconds,
    ): HlsFfmpegPlan {
        try {
            $this->runPlan($plan, $info->duration, $binaries, $resource, $inputAbs, $classifier, $artifacts, $uuid, $masterWriter, $seconds);

            return $plan;
        } catch (HlsTranscodeException $e) {
            if ($e->kind !== FfmpegErrorClassifier::RESOURCE) {
                throw $e;
            }

            Log::warning("HLS resource retry resource=#{$resource->id} threads=1 preset=veryfast", [
                'resource_id' => $resource->id,
                'previous' => mb_substr($e->getMessage(), 0, 500),
            ]);

            $tmpAbs = $artifacts->prepareTmp($uuid, $renditionIds);
            $keyInfoAbs = $artifacts->writeKeyInfo($uuid, $keyAbs);
            $light = $builder->build($info, $inputAbs, $tmpAbs, $keyInfoAbs, [
                'threads' => 1,
                'preset' => 'veryfast',
                'rc_lookahead' => 10,
            ]);

            try {
                $this->runPlan($light, $info->duration, $binaries, $resource, $inputAbs, $classifier, $artifacts, $uuid, $masterWriter, $seconds);
            } catch (HlsTranscodeException $retry) {
                throw HlsTranscodeException::fatal(
                    'فشل التحويل بعد المحاولة المخففة: '.mb_substr($retry->getMessage(), 0, 1200)
                );
            }

            return $light;
        }
    }

    private function runPlan(
        HlsFfmpegPlan $plan,
        float $duration,
        MediaBinaries $binaries,
        SubjectResource $resource,
        string $inputAbs,
        FfmpegErrorClassifier $classifier,
        HlsArtifactStore $artifacts,
        string $uuid,
        HlsMasterPlaylistWriter $masterWriter,
        int $seconds,
    ): void {
        if (! $plan->isSequential()) {
            foreach ($plan->steps as $step) {
                $this->runStep($step, $duration, $binaries, $resource, $inputAbs, $classifier);
            }
            $artifacts->publish($uuid);

            return;
        }

        $published = [];
        $tmpAbs = $artifacts->absolute($artifacts->paths()->tmpDir($uuid));
        $probe = app(FfprobeVideoInspector::class);

        foreach ($plan->steps as $step) {
            try {
                $this->runStep($step, $duration, $binaries, $resource, $inputAbs, $classifier);
            } catch (HlsTranscodeException $e) {
                if ($published !== []) {
                    Log::error("HLS rendition failed resource=#{$resource->id} step={$step->id}; published renditions stay playable", [
                        'resource_id' => $resource->id,
                        'step' => $step->id,
                        'published' => $published,
                        'error' => $e->getMessage(),
                    ]);
                    $resource->forceFill([
                        'hls_error' => 'تعذّرت إحدى الجودات؛ الجودة المتاحة جاهزة للطلاب.',
                    ])->save();

                    return;
                }

                throw $e;
            }

            $published[] = $step->id;
            $masterWriter->write($tmpAbs, $plan, $probe, $published);
            $artifacts->publishLive($uuid, [$step->id]);
            $this->markPlayable($resource, $artifacts, $uuid, $plan, $published, $seconds, complete: false);
        }
    }

    /**
     * @param  list<string>  $publishedIds
     */
    private function markPlayable(
        SubjectResource $resource,
        HlsArtifactStore $artifacts,
        string $uuid,
        HlsFfmpegPlan $plan,
        array $publishedIds,
        int $seconds,
        bool $complete,
    ): void {
        $allIds = array_keys($plan->renditions);
        $done = $complete || $publishedIds === $allIds || count($publishedIds) >= count($allIds);
        $subset = [];
        foreach ($publishedIds as $id) {
            if (isset($plan->renditions[$id])) {
                $subset[$id] = $plan->renditions[$id];
            }
        }

        $resource->forceFill([
            'hls_status' => HlsStatus::Ready,
            'hls_progress' => $done ? 100 : max(50, (int) $resource->hls_progress),
            'hls_error' => $done ? null : $resource->hls_error,
            'hls_path' => $artifacts->paths()->masterPath($uuid),
            'encryption_key_path' => $artifacts->paths()->keyPath($uuid),
            'hls_renditions' => $subset !== [] ? $subset : $plan->renditions,
            'hls_ready_at' => $resource->hls_ready_at ?? now(),
            'duration_seconds' => $seconds > 0 ? $seconds : $resource->duration_seconds,
        ])->save();
    }

    private function runStep(
        HlsEncodeStep $step,
        float $duration,
        MediaBinaries $binaries,
        SubjectResource $resource,
        string $inputAbs,
        FfmpegErrorClassifier $classifier,
    ): void {
        $argv = $binaries->processArgv($step->arguments);
        $process = new Process($argv);
        $process->setTimeout($this->timeout);
        $process->setIdleTimeout(null);

        $span = max(1, $step->progressTo - $step->progressFrom);
        $stepTracker = max(1, (int) config('resource_library.video.progress_step', 5));
        $tracker = new HlsProgressTracker($duration, $stepTracker, function (int $percent) use ($resource, $step, $span) {
            $mapped = min(99, $step->progressFrom + (int) floor(($percent / 100) * $span));
            SubjectResource::query()->whereKey($resource->id)->update(['hls_progress' => $mapped]);
            $this->consoleProgress($mapped);
        });

        $stderr = '';
        $process->run(function (string $type, string $buffer) use ($tracker, &$stderr) {
            if ($type === Process::OUT) {
                $tracker->ingest($buffer);

                return;
            }

            $stderr .= $buffer;
            if (strlen($stderr) > 16384) {
                $stderr = substr($stderr, -8192);
            }
        });

        if ($process->isSuccessful()) {
            return;
        }

        $raw = trim($stderr) !== '' ? trim($stderr) : trim($process->getErrorOutput());
        $this->failFromStderr($resource, $inputAbs, $step, $argv, $process->getExitCode(), $raw, $classifier);
    }

    /**
     * @param  list<string>  $command
     */
    private function failFromStderr(
        SubjectResource $resource,
        string $inputAbs,
        HlsEncodeStep $step,
        array $command,
        ?int $exit,
        string $raw,
        FfmpegErrorClassifier $classifier,
    ): never {
        $kind = $classifier->classify($raw, $exit);
        $headline = $classifier->headline($raw);
        $x264 = $classifier->x264Errors($raw);
        $tail = strlen($raw) > 8192 ? substr($raw, -8192) : $raw;

        Log::error("HLS FFmpeg failed resource=#{$resource->id} step={$step->id} exit={$exit}: {$headline}", [
            'resource_id' => $resource->id,
            'step' => $step->id,
            'input' => $inputAbs,
            'filter' => $step->filterComplex,
            'command' => $command,
            'exit_code' => $exit,
            'kind' => $kind,
            'summary' => $headline,
            'x264_errors' => $x264,
            'stderr_tail' => $tail,
        ]);

        $retryable = $kind === FfmpegErrorClassifier::RESOURCE;
        $message = 'فشل التحويل'.($headline !== '' ? ': '.$headline : '.');

        throw new HlsTranscodeException($message, retryable: $retryable, kind: $kind, stderr: $raw);
    }

    private function consoleProgress(int $percent): void
    {
        if (! app()->runningInConsole() || app()->runningUnitTests()) {
            return;
        }

        fwrite(STDERR, "\r  HLS {$percent}%   ");
    }

    private function ensureMp4Faststart(string $inputAbs, MediaBinaries $binaries, SubjectResource $resource): void
    {
        if (strtolower((string) pathinfo($inputAbs, PATHINFO_EXTENSION)) !== 'mp4') {
            return;
        }

        try {
            $faststart = new Mp4Faststart($binaries);
            if ($faststart->needsRewrite($inputAbs)) {
                $faststart->rewrite($inputAbs);
            }
        } catch (Throwable $e) {
            Log::warning("MP4 faststart skipped before HLS transcode resource=#{$resource->id}", [
                'resource_id' => $resource->id,
                'error' => mb_substr($e->getMessage(), 0, 500),
            ]);
        }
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
