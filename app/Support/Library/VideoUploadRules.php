<?php

namespace App\Support\Library;

use App\Models\SubjectResource;
use App\Services\ResourceLibrary\LibraryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Reject oversized or disallowed videos before copy, FFmpeg, queue, or sendVideo.
 */
final class VideoUploadRules
{
    public const MP4_EXTENSIONS = ['mp4'];

    public const ENCRYPTED_EXTENSIONS = ['mp4', 'mov', 'mkv', 'webm'];

    public const MP4_MIMES = ['video/mp4'];

    public const ENCRYPTED_MIMES = [
        'video/mp4',
        'video/quicktime',
        'video/x-matroska',
        'video/webm',
    ];

    public static function mp4MaxBytes(): int
    {
        $library = (int) config('resource_library.upload.max_mp4_video_bytes', 48 * 1024 * 1024);
        $telegram = (int) config('telegram.chat_video_max_bytes', 48 * 1024 * 1024);
        $caps = array_filter([$library, $telegram], fn (int $bytes) => $bytes > 0);

        return max(1, $caps ? min($caps) : 48 * 1024 * 1024);
    }

    public static function encryptedMaxBytes(): int
    {
        $legacy = (int) config('resource_library.upload.max_video_bytes', 0);
        $encrypted = (int) config('resource_library.upload.max_encrypted_video_bytes', 500 * 1024 * 1024);
        $caps = array_filter([$legacy, $encrypted], fn (int $bytes) => $bytes > 0);

        return max(1, $caps ? min($caps) : 500 * 1024 * 1024);
    }

    public static function maxBytesFor(string $mode): int
    {
        return self::isMp4($mode) ? self::mp4MaxBytes() : self::encryptedMaxBytes();
    }

    /**
     * @return list<string>
     */
    public static function extensionsFor(string $mode): array
    {
        $key = self::isMp4($mode) ? 'mp4_extensions' : 'encrypted_extensions';
        $configured = config('resource_library.upload.'.$key);
        $fallback = self::isMp4($mode) ? self::MP4_EXTENSIONS : self::ENCRYPTED_EXTENSIONS;

        if (! is_array($configured) || $configured === []) {
            return $fallback;
        }

        return array_values(array_unique(array_map(
            fn ($ext) => strtolower(ltrim((string) $ext, '.')),
            $configured,
        )));
    }

    /**
     * @return list<string>
     */
    public static function mimesFor(string $mode): array
    {
        return self::isMp4($mode) ? self::MP4_MIMES : self::ENCRYPTED_MIMES;
    }

    /**
     * @return list<string>
     */
    public static function allVideoExtensions(): array
    {
        return array_values(array_unique(array_merge(
            self::extensionsFor(SubjectResource::STORAGE_MP4),
            self::extensionsFor(SubjectResource::STORAGE_ENCRYPTED),
        )));
    }

    public static function assert(string $mode, int $size, string $filename, ?string $mime = null): void
    {
        $mode = self::normalizeMode($mode);
        $filename = trim($filename);
        $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
        $allowed = self::extensionsFor($mode);

        if ($extension === '' || ! in_array($extension, $allowed, true)) {
            throw LibraryException::invalid(self::formatMessage($mode, $allowed), 'video_format');
        }

        $max = self::maxBytesFor($mode);
        if ($size > $max) {
            throw LibraryException::invalid(
                'حجم الفيديو ('.UploadLimits::human($size).') أكبر من الحد المسموح ('.UploadLimits::human($max).').',
                'video_too_large',
            );
        }

        $mime = strtolower(trim((string) $mime));
        if ($mime !== '' && $mime !== 'application/octet-stream') {
            if (! in_array($mime, self::mimesFor($mode), true)) {
                throw LibraryException::invalid(self::formatMessage($mode, $allowed), 'video_format');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function assertFromResourcePayload(array $data, ?UploadedFile $file = null): void
    {
        if (($data['type'] ?? '') !== 'video') {
            return;
        }

        if (! empty($data['url']) && empty($data['uploaded_path']) && $file === null) {
            return;
        }

        $mode = self::normalizeMode((string) ($data['storage_mode'] ?? SubjectResource::STORAGE_ENCRYPTED));
        $filename = (string) ($data['original_filename'] ?? '');
        $size = 0;
        $mime = null;

        if ($file) {
            $filename = $filename !== '' ? $filename : (string) $file->getClientOriginalName();
            $size = (int) $file->getSize();
            $mime = $file->getMimeType() ?: $file->getClientMimeType();
        } elseif (! empty($data['uploaded_path'])) {
            $path = (string) $data['uploaded_path'];
            $disk = Storage::disk((string) config('resource_library.disk', 'protected_videos'));
            if ($disk->exists($path)) {
                $size = (int) $disk->size($path);
            }
            if ($filename === '') {
                $filename = basename($path);
            }
        } else {
            return;
        }

        self::assert($mode, $size, $filename, $mime);
    }

    public static function assertFromChunk(Request $request): void
    {
        $filename = (string) $request->input('resumableFilename', '');
        $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
        $mode = (string) $request->input('storage_mode', '');

        if ($mode === '' && ! in_array($extension, self::allVideoExtensions(), true)) {
            return;
        }

        self::assert(
            $mode !== '' ? $mode : SubjectResource::STORAGE_ENCRYPTED,
            (int) $request->input('resumableTotalSize', 0),
            $filename,
            (string) $request->input('resumableType', ''),
        );
    }

    public static function allowsEncryptedQueue(SubjectResource $resource): bool
    {
        if (! $resource->isVideo() || $resource->isExternalLink() || $resource->storageMode() === SubjectResource::STORAGE_MP4) {
            return false;
        }

        $size = (int) ($resource->size_bytes ?? 0);
        if ($size > self::encryptedMaxBytes()) {
            return false;
        }

        $filename = (string) ($resource->original_filename ?: $resource->url);
        $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));

        return $extension === '' || in_array($extension, self::extensionsFor(SubjectResource::STORAGE_ENCRYPTED), true);
    }

    private static function isMp4(string $mode): bool
    {
        return self::normalizeMode($mode) === SubjectResource::STORAGE_MP4;
    }

    private static function normalizeMode(string $mode): string
    {
        return $mode === SubjectResource::STORAGE_MP4
            ? SubjectResource::STORAGE_MP4
            : SubjectResource::STORAGE_ENCRYPTED;
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function formatMessage(string $mode, array $allowed): string
    {
        if (self::isMp4($mode)) {
            return 'وضع MP4 يقبل ملفات ‎.mp4 فقط (صيغة video/mp4).';
        }

        return 'صيغة الفيديو غير مدعومة. الصيغ المسموحة: '.implode(', ', $allowed).'.';
    }
}
