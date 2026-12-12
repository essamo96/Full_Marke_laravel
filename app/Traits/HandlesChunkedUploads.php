<?php

namespace App\Traits;

use App\Services\ResourceLibrary\LibraryException;
use App\Support\Library\ChunkUploads;
use App\Support\Library\ResumableChunkHandler;
use App\Support\Library\UploadLimits;
use App\Support\Library\VideoUploadRules;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File as FileFacade;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Pion\Laravel\ChunkUpload\Exceptions\UploadMissingFileException;
use Pion\Laravel\ChunkUpload\Handler\HandlerFactory;
use Pion\Laravel\ChunkUpload\Receiver\FileReceiver;
use Pion\Laravel\ChunkUpload\Storage\ChunkStorage;
use Throwable;

trait HandlesChunkedUploads
{
    /** Seconds allowed for the last-chunk merge of a multi-hundred-MB video. */
    private const CHUNK_MERGE_TIME_LIMIT = 300;

    /** A merge slower than this is logged as a warning. */
    private const SLOW_MERGE_SECONDS = 30;

    /**
     * Receives one chunk of a resumable.js upload. The request that brings the last missing part
     * (in whatever order the parts arrive) merges them, and the full file is moved into the private
     * "incoming" area, ready to be attached to a lesson resource.
     */
    public function receiveChunkedUpload(Request $request)
    {
        $this->extendTimeLimitForChunkMerge();
        ChunkUploads::pruneOccasionally();

        try {
            VideoUploadRules::assertFromChunk($request);
        } catch (LibraryException $e) {
            $this->rejectChunk($request, $e->getMessage());
        }

        $maxBytes = UploadLimits::maxFileBytes();

        // refuse a too-big file on its first chunk, not after gigabytes went through
        if ((int) $request->input('resumableTotalSize') > $maxBytes) {
            $this->rejectChunk($request, 'حجم الملف أكبر من الحد المسموح ('.UploadLimits::human($maxBytes).').');
        }

        $this->validateChunkPart($request);

        if (! ChunkUploads::isResumable($request)) {
            return $this->receiveWith($request, HandlerFactory::classFromRequest($request), null);
        }

        $fileId = ChunkUploads::fileId($request);

        try {
            return ChunkUploads::locked($fileId, fn () => $this->receiveWith($request, ResumableChunkHandler::class, $fileId));
        } catch (LockTimeoutException) {
            Log::warning('library.upload.lock-timeout', ChunkUploads::context($request, ['parts_on_disk' => ChunkUploads::partsOnDisk($fileId)]));

            // not a permanent error: resumable.js sends the part again
            return response()->json(['message' => 'السيرفر يجمّع هذا الملف الآن؛ سيُعاد إرسال الجزء تلقائياً.'], 503);
        }
    }

    /**
     * resumable.js "testChunks" probe: 200 when this chunk is already on disk from an earlier
     * attempt (the browser skips it), 204 when it must be sent. The last chunk is always sent
     * again because its request is the one that merges the parts. Once the upload was merged,
     * every probe answers 200 with the merge result, so a browser that lost that answer still
     * gets the file's path.
     */
    public function chunkUploadStatus(Request $request): Response|JsonResponse
    {
        $number = (int) $request->query('resumableChunkNumber');
        $total = (int) $request->query('resumableTotalChunks');
        $size = (int) $request->query('resumableCurrentChunkSize');
        $fileId = ChunkUploads::fileId($request);

        if ($fileId === null || $number < 1 || $size < 1) {
            return response()->noContent();
        }

        if ($done = ChunkUploads::completed($fileId)) {
            return response()->json($done + ['resumed' => true]);
        }

        if ($number >= $total) {
            return response()->noContent();
        }

        $part = ChunkUploads::partPath($fileId, $number);
        $disk = ChunkStorage::storage()->disk();

        if ($disk->exists($part) && $disk->size($part) === $size) {
            return response('', 200);
        }

        return response()->noContent();
    }

    /** The upload was cancelled or refused for good: its parts will never be merged. */
    public function discardChunkParts(Request $request): JsonResponse
    {
        $request->validate([
            'resumableIdentifier' => 'required|string|max:100',
            'resumableFilename' => 'required|string|max:255',
        ]);

        $fileId = ChunkUploads::fileId($request);

        try {
            $parts = ChunkUploads::locked($fileId, fn () => ChunkUploads::discard($fileId), 10);
        } catch (LockTimeoutException) {
            // a part is being stored or merged right now; the stale-part pruning removes it later
            return response()->json(['success' => false, 'parts' => 0], 409);
        }

        if ($parts > 0) {
            Log::info('library.upload.parts-discarded', ChunkUploads::context($request, [
                'parts' => $parts,
                'reason' => (string) $request->input('reason', 'cancelled'),
            ]));
        }

        return response()->json(['success' => true, 'parts' => $parts]);
    }

    /**
     * What the browser saw and the server could not: a chunk that timed out, stalled or was
     * dropped on the way, and an upload given up after its retries.
     */
    public function reportUploadProblem(Request $request): Response
    {
        $data = $request->validate([
            'reason' => 'required|string|in:timeout,stalled,network,http,gave-up,no-path',
            'resumableIdentifier' => 'required|string|max:100',
            'resumableFilename' => 'nullable|string|max:255',
            'resumableChunkNumber' => 'nullable|integer|min:0',
            'resumableTotalChunks' => 'nullable|integer|min:0',
            'resumableTotalSize' => 'nullable|integer|min:0',
            'status' => 'nullable|integer|min:0|max:999',
            'attempt' => 'nullable|integer|min:0|max:1000',
            'seconds' => 'nullable|numeric|min:0|max:100000',
            'compressed' => 'nullable|boolean',
        ]);

        $level = $data['reason'] === 'gave-up' || $data['reason'] === 'no-path' ? 'error' : 'warning';
        Log::{$level}('library.upload.client-'.$data['reason'], ChunkUploads::context($request, array_filter([
            'http_status' => $data['status'] ?? null,
            'attempt' => $data['attempt'] ?? null,
            'seconds' => $data['seconds'] ?? null,
            'compressed' => $data['compressed'] ?? null,
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 160),
        ], fn ($value) => $value !== null)));

        return response()->noContent();
    }

    /**
     * Stores the part under this upload's lock (`$fileId`) and, when every part is there, merges
     * them and parks the file in incoming/.
     */
    private function receiveWith(Request $request, string $handlerClass, ?string $fileId): JsonResponse
    {
        if ($fileId !== null && ($done = ChunkUploads::completed($fileId))) {
            Log::info('library.upload.already-complete', ChunkUploads::context($request));

            return response()->json($done + ['resumed' => true]);
        }

        $receiver = new FileReceiver('file', $request, $handlerClass);

        if (! $receiver->isUploaded()) {
            throw new UploadMissingFileException;
        }

        $started = microtime(true);

        try {
            $save = $receiver->receive();
        } catch (Throwable $e) {
            Log::error('library.upload.chunk-failed', ChunkUploads::context($request, [
                'error' => $e->getMessage(),
                'exception' => get_class($e),
                'parts_on_disk' => $fileId !== null ? ChunkUploads::partsOnDisk($fileId) : null,
            ]));

            throw $e;
        }

        if (! $save->isFinished()) {
            return response()->json([
                'done' => $save->handler()->getPercentageDone(),
            ]);
        }

        $payload = $this->parkMergedFile($request, $save->getFile(), $fileId);
        $seconds = round(microtime(true) - $started, 1);

        if ($fileId !== null) {
            ChunkUploads::finished($fileId, $payload);
        }

        $context = ChunkUploads::context($request, ['merge_seconds' => $seconds, 'path' => $payload['path']]);
        $seconds > self::SLOW_MERGE_SECONDS
            ? Log::warning('library.upload.slow-merge', $context)
            : Log::info('library.upload.completed', $context);

        return response()->json($payload);
    }

    /** Moves the merged file into incoming/ after checking nothing went missing on the way. */
    private function parkMergedFile(Request $request, UploadedFile $merged, ?string $fileId): array
    {
        $expected = (int) $request->input('resumableTotalSize', 0);
        $actual = (int) @filesize($merged->getPathname());

        if ($expected > 0 && $actual !== $expected) {
            Log::error('library.upload.size-mismatch', ChunkUploads::context($request, [
                'merged_bytes' => $actual,
                'parts_on_disk' => $fileId !== null ? ChunkUploads::partsOnDisk($fileId) : null,
            ]));
            @unlink($merged->getPathname());
            if ($fileId !== null) {
                ChunkUploads::discard($fileId);
            }

            throw ValidationException::withMessages([
                'file' => 'وصل الملف ناقصاً إلى السيرفر. أعد اختيار الملف لرفعه من جديد.',
            ]);
        }

        $originalName = $request->input('resumableFilename', $merged->getClientOriginalName());
        $extension = strtolower($merged->getClientOriginalExtension() ?: pathinfo($originalName, PATHINFO_EXTENSION));
        $uploadId = (string) Str::uuid();
        $finalName = $uploadId.'.'.$extension;

        $directory = rtrim((string) config('resource_library.incoming_directory', 'incoming'), '/');
        $targetDir = Storage::disk(config('resource_library.disk', 'protected_videos'))->path($directory);
        FileFacade::ensureDirectoryExists($targetDir);

        try {
            $merged->move($targetDir, $finalName);
        } catch (Throwable $e) {
            Log::error('library.upload.merge-failed', ChunkUploads::context($request, [
                'stage' => 'move-to-incoming',
                'error' => $e->getMessage(),
            ]));

            throw $e;
        }
        @unlink($merged->getPathname());

        return [
            'done' => 100,
            'upload_id' => $uploadId,
            'path' => $directory.'/'.$finalName,
            'original_filename' => $originalName,
        ];
    }

    /** Validates the uploaded part, logging why a chunk was refused. */
    private function validateChunkPart(Request $request): void
    {
        $videoExtensions = implode(',', VideoUploadRules::allVideoExtensions());
        $tooBigForPhp = 'لم يصل جزء الملف إلى السيرفر؛ حجم الجزء أكبر من حدود السيرفر ('.UploadLimits::human(UploadLimits::serverRequestBytes()).'). حدّث الصفحة وأعد الرفع.';

        try {
            // Note: this validates one chunk at a time, not the whole file — a mid-file
            // chunk's raw bytes won't carry the format's magic header, so we check the
            // (client-supplied) extension only and never content-sniff with `mimes`.
            $request->validate([
                'file' => 'required|file|extensions:pdf,doc,docx,ppt,pptx,xls,xlsx,'.$videoExtensions,
            ], [
                // PHP drops a part bigger than upload_max_filesize: the file then "failed to upload"
                'file.required' => $tooBigForPhp,
                'file.uploaded' => $tooBigForPhp,
                'file.extensions' => 'نوع الملف غير مدعوم.',
            ]);
        } catch (ValidationException $e) {
            $part = $request->file('file');
            Log::warning('library.upload.chunk-rejected', ChunkUploads::context($request, [
                'errors' => $e->errors(),
                // 3 (UPLOAD_ERR_PARTIAL): the connection dropped while the part was being sent
                'php_upload_error' => $part instanceof UploadedFile ? $part->getError() : 'no file part',
                'content_length' => (int) $request->header('Content-Length'),
            ]));

            throw $e;
        }
    }

    private function rejectChunk(Request $request, string $message): never
    {
        Log::warning('library.upload.chunk-rejected', ChunkUploads::context($request, ['errors' => ['file' => [$message]]]));

        throw ValidationException::withMessages(['file' => $message]);
    }

    /**
     * The last chunk concatenates every part on disk. PHP's default 30–120s
     * max_execution_time cuts that merge off near 99% on large videos.
     */
    private function extendTimeLimitForChunkMerge(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(self::CHUNK_MERGE_TIME_LIMIT);
        }
        @ini_set('max_execution_time', (string) self::CHUNK_MERGE_TIME_LIMIT);
    }
}
