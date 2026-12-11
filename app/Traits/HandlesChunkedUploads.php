<?php

namespace App\Traits;

use App\Services\ResourceLibrary\LibraryException;
use App\Support\Library\UploadLimits;
use App\Support\Library\VideoUploadRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File as FileFacade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Pion\Laravel\ChunkUpload\Exceptions\UploadMissingFileException;
use Pion\Laravel\ChunkUpload\Handler\HandlerFactory;
use Pion\Laravel\ChunkUpload\Receiver\FileReceiver;

trait HandlesChunkedUploads
{
    /** Seconds allowed for the last-chunk merge of a multi-hundred-MB video. */
    private const CHUNK_MERGE_TIME_LIMIT = 300;

    /**
     * Receives one chunk of a resumable.js upload. When the last chunk
     * arrives, the package merges every part into the full file and we move
     * it into the private "incoming" area, ready to be attached to a lesson
     * resource.
     */
    public function receiveChunkedUpload(Request $request)
    {
        $this->extendTimeLimitForChunkMerge();

        try {
            VideoUploadRules::assertFromChunk($request);
        } catch (LibraryException $e) {
            throw ValidationException::withMessages([
                'file' => $e->getMessage(),
            ]);
        }

        $maxBytes = UploadLimits::maxFileBytes();

        // refuse a too-big file on its first chunk, not after gigabytes went through
        if ((int) $request->input('resumableTotalSize') > $maxBytes) {
            throw ValidationException::withMessages([
                'file' => 'حجم الملف أكبر من الحد المسموح ('.UploadLimits::human($maxBytes).').',
            ]);
        }

        $videoExtensions = implode(',', VideoUploadRules::allVideoExtensions());

        // Note: this validates one chunk at a time, not the whole file — a mid-file
        // chunk's raw bytes won't carry the format's magic header, so we check the
        // (client-supplied) extension only and never content-sniff with `mimes`.
        $request->validate([
            'file' => 'required|file|extensions:pdf,doc,docx,ppt,pptx,xls,xlsx,'.$videoExtensions,
        ], [
            // PHP drops a part bigger than upload_max_filesize: the file then "failed to upload"
            'file.required' => 'لم يصل جزء الملف إلى السيرفر؛ حجم الجزء أكبر من حدود السيرفر ('.UploadLimits::human(UploadLimits::serverRequestBytes()).'). حدّث الصفحة وأعد الرفع.',
            'file.uploaded' => 'لم يصل جزء الملف إلى السيرفر؛ حجم الجزء أكبر من حدود السيرفر ('.UploadLimits::human(UploadLimits::serverRequestBytes()).'). حدّث الصفحة وأعد الرفع.',
            'file.extensions' => 'نوع الملف غير مدعوم.',
        ]);

        $receiver = new FileReceiver('file', $request, HandlerFactory::classFromRequest($request));

        if (! $receiver->isUploaded()) {
            throw new UploadMissingFileException;
        }

        $save = $receiver->receive();

        if (! $save->isFinished()) {
            $handler = $save->handler();

            return response()->json([
                'done' => $handler->getPercentageDone(),
            ]);
        }

        $uploadedFile = $save->getFile();

        $originalName = $request->input('resumableFilename', $uploadedFile->getClientOriginalName());
        $extension = strtolower($uploadedFile->getClientOriginalExtension() ?: pathinfo($originalName, PATHINFO_EXTENSION));
        $uploadId = (string) Str::uuid();
        $finalName = $uploadId.'.'.$extension;

        $directory = rtrim((string) config('resource_library.incoming_directory', 'incoming'), '/');
        $targetDir = Storage::disk(config('resource_library.disk', 'protected_videos'))->path($directory);
        FileFacade::ensureDirectoryExists($targetDir);

        $uploadedFile->move($targetDir, $finalName);
        @unlink($uploadedFile->getPathname());

        return response()->json([
            'done' => 100,
            'upload_id' => $uploadId,
            'path' => $directory.'/'.$finalName,
            'original_filename' => $originalName,
        ]);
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
