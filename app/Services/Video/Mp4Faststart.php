<?php

namespace App\Services\Video;

use Symfony\Component\Process\Process;

/**
 * Detects an MP4 whose `moov` atom sits after `mdat` (typical camera/screen-recorder
 * export) and remuxes with `-c copy -movflags +faststart` so playback can start
 * before the whole file is downloaded. No re-encode: quality is unchanged.
 */
final class Mp4Faststart
{
    public function __construct(private readonly MediaBinaries $binaries) {}

    /**
     * True when `mdat` appears before `moov` — the player must download the tail first.
     */
    public function needsRewrite(string $absolutePath): bool
    {
        if (! is_file($absolutePath) || filesize($absolutePath) < 16) {
            return false;
        }

        $handle = fopen($absolutePath, 'rb');
        if ($handle === false) {
            return false;
        }

        try {
            $seenMdat = false;
            $offset = 0;
            $fileSize = filesize($absolutePath);

            while ($offset + 8 <= $fileSize) {
                if (fseek($handle, $offset) !== 0) {
                    return false;
                }

                $header = fread($handle, 8);
                if ($header === false || strlen($header) < 8) {
                    break;
                }

                $size = unpack('N', substr($header, 0, 4))[1];
                $type = substr($header, 4, 4);
                $headerLen = 8;

                if ($size === 1) {
                    $wide = fread($handle, 8);
                    if ($wide === false || strlen($wide) < 8) {
                        break;
                    }
                    $size = unpack('J', $wide)[1];
                    $headerLen = 16;
                } elseif ($size === 0) {
                    $size = $fileSize - $offset;
                }

                if ($size < $headerLen) {
                    break;
                }

                if ($type === 'moov') {
                    return $seenMdat;
                }
                if ($type === 'mdat') {
                    $seenMdat = true;
                }

                $offset += $size;
            }
        } finally {
            fclose($handle);
        }

        return false;
    }

    public function rewrite(string $absolutePath): void
    {
        if (! $this->binaries->ffmpegExists()) {
            throw HlsTranscodeException::fatal('FFmpeg غير مثبت على الخادم.');
        }

        $dir = dirname($absolutePath);
        $tmp = $dir.DIRECTORY_SEPARATOR.'.faststart-'.bin2hex(random_bytes(6)).'.mp4';

        $process = new Process([
            $this->binaries->ffmpeg(),
            '-hide_banner',
            '-y',
            '-i', $absolutePath,
            '-c', 'copy',
            '-movflags', '+faststart',
            $tmp,
        ]);
        $process->setTimeout((int) config('resource_library.video.faststart_timeout', 600));
        $process->run();

        if (! $process->isSuccessful() || ! is_file($tmp) || filesize($tmp) < 16) {
            @unlink($tmp);
            $detail = trim($process->getErrorOutput());
            throw new HlsTranscodeException(
                'فشل نقل moov إلى أول الملف'.($detail !== '' ? ': '.mb_substr($detail, -500) : '.'),
                retryable: false,
            );
        }

        $backup = $absolutePath.'.bak-faststart';
        if (! @rename($absolutePath, $backup)) {
            @unlink($tmp);
            throw HlsTranscodeException::fatal('تعذّر استبدال ملف الفيديو بعد faststart.');
        }

        if (! @rename($tmp, $absolutePath)) {
            @rename($backup, $absolutePath);
            @unlink($tmp);
            throw HlsTranscodeException::fatal('تعذّر استبدال ملف الفيديو بعد faststart.');
        }

        @unlink($backup);
    }
}
