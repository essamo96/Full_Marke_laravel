<?php

namespace App\Support\Library;

use Pion\Laravel\ChunkUpload\Handler\ResumableJSUploadHandler;

/**
 * resumable.js handler that merges as soon as every part is on disk, whichever request brings
 * the last missing one.
 *
 * The stock handler merges only in the request of the highest chunk number and waits 500 ms for
 * the others: when that chunk overtakes an earlier one (a retried part, parallel uploads on a slow
 * line) it merges a file with a hole in it and the late part is left behind as an orphan.
 * Requests of one upload are serialised by ChunkUploads::lock(), so exactly one of them merges.
 */
class ResumableChunkHandler extends ResumableJSUploadHandler
{
    public function requiresFinalChunkOnLastChunk(): bool
    {
        return false;
    }
}
