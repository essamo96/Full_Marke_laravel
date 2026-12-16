<?php

namespace App\Http\Controllers\Student;

use App\Enums\HlsStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Student\Concerns\AuthorizesStudentResourceAccess;
use App\Http\Middleware\AuthenticateTelegramMiniApp;
use App\Models\DocumentAccessLog;
use App\Models\Registration;
use App\Models\SubjectResource;
use App\Models\VideoAccessLog;
use App\Services\StudentAccessDenialService;
use App\Services\Telegram\TelegramSettings;
use App\Services\Telegram\TelegramSignedToken;
use App\Services\Video\HlsArtifactStore;
use App\Services\Video\HlsPlaylistRewriter;
use App\Services\Video\ProtectedMediaSender;
use App\Session\ReadOnlySessionHandler;
use App\Support\StudentAccessError;
use App\Support\StudentDeviceLock;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class VideoStreamController extends Controller
{
    use AuthorizesStudentResourceAccess;

    /**
     * Files that make up an HLS rendition all live flat inside the same
     * per-resource directory, so we only need to allow the extensions that
     * legitimately appear there.
     */
    private const ALLOWED_EXTENSIONS = ['m3u8', 'key', 'ts'];

    /** Minimum grace after the video length so buffering / rewatches still fit. */
    private const TOKEN_MIN_GRACE_SECONDS = 30 * 60;

    /** Hard ceiling so a missing/wrong duration cannot mint a forever token. */
    private const TOKEN_MAX_TTL_SECONDS = 8 * 60 * 60;

    /** Fallback TTL when duration_seconds is unknown. */
    private const TOKEN_DEFAULT_TTL_SECONDS = 4 * 60 * 60;

    /**
     * Skip repeated gate + session SQL on .ts hits for this many seconds.
     * File store stays cheap on shared hosting (unlike CACHE_STORE=database).
     */
    private const SEGMENT_AUTH_CACHE_SECONDS = 45;

    private function authorizeAccess(SubjectResource $resource): void
    {
        $this->authorizeStudentResource($resource);
    }

    /**
     * Token lives for the lesson length + grace (25%, min 30 minutes),
     * capped at 8 hours. Unknown duration → 4 hours.
     */
    private function tokenExpiresAt(SubjectResource $resource): Carbon
    {
        $duration = $this->resolveDurationSeconds($resource);

        if ($duration <= 0) {
            $ttl = self::TOKEN_DEFAULT_TTL_SECONDS;
        } else {
            $grace = max(self::TOKEN_MIN_GRACE_SECONDS, (int) round($duration * 0.25));
            $ttl = $duration + $grace;
        }

        $ttl = min($ttl, self::TOKEN_MAX_TTL_SECONDS);

        // روابط تيليجرام الموقّعة: 10 دقائق ومربوطة بالجهاز/الشبكة في assertPlayableSession.
        if (request()->routeIs('telegram.*')) {
            $ttl = min($ttl, 10 * 60);
        }

        return now()->addSeconds($ttl);
    }

    /**
     * Session TTL uses duration written by the transcode job (or ingest).
     * Never probe with ffprobe/ffmpeg on a student request — that delayed first frame.
     */
    private function resolveDurationSeconds(SubjectResource $resource): int
    {
        return max(0, (int) ($resource->duration_seconds ?? 0));
    }

    /**
     * Starts a playback session bound to this browser's device cookie.
     * Students with max_devices > 1 may hold one active stream per allowed
     * device (up to that limit); starting on a device replaces only that
     * device's previous open session — other allowed devices keep watching.
     */
    public function startSession(Request $request, SubjectResource $resource)
    {
        $this->authorizeAccess($resource);
        $this->ensureResourceFileExists($resource);

        abort_unless($resource->isVideo() && $resource->isReady(), 409, 'الفيديو غير جاهز للعرض بعد.');

        $student = Auth::guard('student')->user();
        $deviceId = StudentDeviceLock::read($request);
        $denials = app(StudentAccessDenialService::class);

        if ($deviceId === '') {
            $chatId = (int) data_get($request->session()->get(AuthenticateTelegramMiniApp::SESSION_KEY), 'chat_id');
            if ($chatId < 1) {
                $chatId = (int) (app(TelegramSignedToken::class)->fromRequest($request)['cid'] ?? 0);
            }
            if ($chatId > 0) {
                $deviceId = 'tg-'.$chatId;
                StudentDeviceLock::remember($request, $deviceId);
            }
        }

        if ($deviceId === '') {
            $denials->deny(StudentAccessError::DEV_UNKNOWN, 'الجهاز غير معرّف — أعد تسجيل الدخول.', $student, $resource);
        }

        $lockOn = StudentDeviceLock::enabledFor($student);
        $allowedDevices = $student->locked_device_ids;
        $telegramDevice = str_starts_with($deviceId, 'tg-');
        // Mid-session first visit before login stamped a device should still
        // match; if the account already has locks, require membership.
        // Telegram Mini App uses a synthetic tg-{chatId} device that is not
        // claimed as a portal slot (OTP / max_devices) but is still bound
        // to the playback session token.
        if ($lockOn && ! $telegramDevice && ! empty($allowedDevices) && ! in_array($deviceId, $allowedDevices, true)) {
            $denials->deny(StudentAccessError::DEV_NOT_ALLOWED, 'هذا الجهاز غير مصرّح له بتشغيل الفيديو.', $student, $resource);
        }

        $maxDevices = StudentDeviceLock::cap($student->max_devices);

        // Close any previous open session on THIS device only.
        VideoAccessLog::where('student_id', $student->id)
            ->where('device_id', $deviceId)
            ->whereNull('ended_at')
            ->update(['ended_at' => now()]);

        // Also expire stale open rows (TTL elapsed but ended_at still null).
        VideoAccessLog::where('student_id', $student->id)
            ->whereNull('ended_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['ended_at' => now()]);

        // Cap concurrent streams across devices to max_devices (one per slot).
        $activeOther = VideoAccessLog::where('student_id', $student->id)
            ->whereNull('ended_at')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->where(function ($q) use ($deviceId) {
                $q->whereNull('device_id')->orWhere('device_id', '!=', $deviceId);
            })
            ->orderBy('created_at')
            ->get();

        // With the device lock OFF other devices may keep watching at the same time.
        $overflow = $lockOn ? $activeOther->count() - ($maxDevices - 1) : 0;
        if ($overflow > 0) {
            $activeOther->take($overflow)->each(function (VideoAccessLog $log) {
                $log->update(['ended_at' => now()]);
            });
        }

        $expiresAt = $this->tokenExpiresAt($resource);

        $log = VideoAccessLog::create([
            'subject_resource_id' => $resource->id,
            'student_id' => $student->id,
            'session_token' => Str::random(48),
            'device_id' => $deviceId,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'last_seen_at' => now(),
            'expires_at' => $expiresAt,
        ]);

        $token = $log->session_token;
        $store = app(HlsArtifactStore::class);
        $uuid = $store->paths()->uuidFromResource($resource);
        $useHls = $resource->hasHls() && $store->masterExists($uuid);
        $routePrefix = $this->videoRoutePrefix($request);
        $playQuery = $this->playQuery($request, $token);
        $liveRenditions = $useHls ? $store->publishedRenditions($uuid) : [];
        $hlsStatus = $resource->hls_status instanceof HlsStatus
            ? $resource->hls_status->value
            : (string) ($resource->hls_status ?: HlsStatus::None->value);
        $adaptivePreparing = ! $useHls
            && $resource->storageMode() !== SubjectResource::STORAGE_MP4
            && in_array($hlsStatus, [HlsStatus::Queued->value, HlsStatus::Processing->value], true);

        $payload = [
            'success' => true,
            'kind' => $useHls ? 'hls' : 'mp4',
            'hls_status' => $hlsStatus,
            'hls_progress' => (int) $resource->hls_progress,
            'hls_renditions' => $liveRenditions,
            'adaptive_preparing' => $adaptivePreparing,
            'session_token' => $token,
            'expires_at' => $expiresAt->toIso8601String(),
            'expires_in' => max(0, $expiresAt->getTimestamp() - now()->getTimestamp()),
            'stream_url' => route($routePrefix.'.video.stream', ['resource' => $resource]).$playQuery,
            'heartbeat_url' => route($routePrefix.'.video.heartbeat', ['resource' => $resource]).$playQuery,
            'heartbeat_interval' => (int) config('resource_library.video.heartbeat_interval_seconds', 120),
            'can_save' => $this->canSaveOffline($request, $student, $resource, $useHls, $routePrefix),
        ];

        if ($useHls) {
            $payload['master_url'] = route($routePrefix.'.video.hls.master', ['resource' => $resource]).$playQuery;
            $payload['variant_urls'] = collect($liveRenditions)
                ->mapWithKeys(fn (string $rendition) => [
                    $rendition => route($routePrefix.'.video.hls.variant', [
                        'resource' => $resource,
                        'rendition' => $rendition,
                    ]).$playQuery,
                ])
                ->all();
        }

        return response()->json($payload);
    }

    /**
     * Streams the MP4 file securely using Range requests, referer locks,
     * device binding, and a duration-based token expiry.
     */
    public function stream(Request $request, SubjectResource $resource)
    {
        $this->keepSessionReadOnly($request);
        $this->assertPlayableSession($request, $resource);
        $this->ensureResourceFileExists($resource, needsOriginal: true);

        return $this->serveProtectedFile((string) $resource->url, 'video/mp4', 'no-store, private', allowAccel: true);
    }

    /**
     * Tiny keep-alive so a long watch on a weak connection does not lose the
     * session. Extends expires_at but never past created_at + absolute max.
     */
    public function heartbeat(Request $request, SubjectResource $resource)
    {
        $log = $this->assertPlayableSession($request, $resource);

        $hours = (int) config('resource_library.video.session_absolute_max_hours', 8);
        $absoluteCap = $log->created_at->copy()->addHours(max(1, $hours));
        $desired = $this->tokenExpiresAt($resource);
        $newExpiry = $desired->lt($absoluteCap) ? $desired : $absoluteCap;

        if ($log->expires_at === null || $newExpiry->gt($log->expires_at)) {
            $log->update(['expires_at' => $newExpiry]);
        } else {
            $newExpiry = $log->expires_at;
        }

        $store = app(HlsArtifactStore::class);
        $uuid = $store->paths()->uuidFromResource($resource);

        return response()->json([
            'ok' => true,
            'expires_in' => max(0, $newExpiry->getTimestamp() - now()->getTimestamp()),
            'hls_renditions' => $resource->hasHls() ? $store->publishedRenditions($uuid) : [],
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function hlsMaster(Request $request, SubjectResource $resource, HlsPlaylistRewriter $rewriter)
    {
        $this->keepSessionReadOnly($request);
        $this->assertPlayableSession($request, $resource);
        $this->assertHlsReady($resource);

        $store = app(HlsArtifactStore::class);
        $uuid = $store->paths()->uuidFromResource($resource);
        $relative = $store->paths()->masterPath($uuid);
        abort_unless($store->disk()->exists($relative), 404);

        $token = (string) $request->query('st');
        $routePrefix = $this->videoRoutePrefix($request);
        $playQuery = $this->playQuery($request, $token);
        $body = $rewriter->rewriteMaster(
            $store->disk()->get($relative),
            fn (string $rendition) => route($routePrefix.'.video.hls.variant', [
                'resource' => $resource,
                'rendition' => $rendition,
            ]).$playQuery,
        );

        return response($body, 200, [
            'Content-Type' => 'application/vnd.apple.mpegurl',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function hlsVariant(Request $request, SubjectResource $resource, string $rendition, HlsPlaylistRewriter $rewriter)
    {
        $this->keepSessionReadOnly($request);
        $this->assertPlayableSession($request, $resource);
        $this->assertHlsReady($resource);
        $rendition = $this->assertRendition($rendition);

        $store = app(HlsArtifactStore::class);
        $uuid = $store->paths()->uuidFromResource($resource);
        $relative = $store->paths()->variantIndex($uuid, $rendition);
        abort_unless($store->disk()->exists($relative), 404);

        $token = (string) $request->query('st');
        $routePrefix = $this->videoRoutePrefix($request);
        $playQuery = $this->playQuery($request, $token);
        $keyUrl = route($routePrefix.'.video.hls.key', ['resource' => $resource]).$playQuery;
        $body = $rewriter->rewriteVariant(
            $store->disk()->get($relative),
            fn (string $segment) => route($routePrefix.'.video.hls.segment', [
                'resource' => $resource,
                'rendition' => $rendition,
                'segment' => $segment,
            ]).$playQuery,
            $keyUrl,
        );

        return response($body, 200, [
            'Content-Type' => 'application/vnd.apple.mpegurl',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function hlsSegment(Request $request, SubjectResource $resource, string $rendition, string $segment)
    {
        $this->keepSessionReadOnly($request);
        $this->assertPlayableSession($request, $resource, touchLastSeen: false);
        $this->assertHlsReady($resource);
        $rendition = $this->assertRendition($rendition);
        abort_unless(preg_match('/^seg_\d{4}\.ts$/', $segment) === 1, 404);

        $store = app(HlsArtifactStore::class);
        $uuid = $store->paths()->uuidFromResource($resource);
        $relative = $store->paths()->hlsDir($uuid).'/'.$rendition.'/'.$segment;

        $cache = (int) config('resource_library.video.segment_cache_seconds', 3600);

        return $this->serveProtectedFile($relative, 'video/mp2t', 'private, max-age='.$cache.', immutable', allowAccel: true);
    }

    public function hlsKey(Request $request, SubjectResource $resource)
    {
        $this->keepSessionReadOnly($request);
        $this->assertPlayableSession($request, $resource);
        $this->assertHlsReady($resource);

        $store = app(HlsArtifactStore::class);
        $uuid = $store->paths()->uuidFromResource($resource);
        $relative = $this->safeRelative($store->paths()->keyPath($uuid));
        $disk = Storage::disk('protected_videos');
        abort_unless($disk->exists($relative), 404);

        // AES-128 keys never leave Laravel — no X-Accel / X-Sendfile.
        return response($disk->get($relative), 200, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Serves the raw bytes of a document attachment from the private disk to
     * the in-page canvas viewer (never as a native browser PDF plugin, whose
     * built-in toolbar would trivially bypass the watermark/deterrents). Each
     * view is logged for an audit trail — the same "make leaks traceable"
     * approach used for videos, since outright preventing a save/screenshot
     * of rendered content isn't technically possible.
     */
    public function file(Request $request, SubjectResource $resource): Response
    {
        $this->authorizeAccess($resource);

        abort_if($resource->isVideo(), 404);
        if ($resource->isExternalLink()) {
            return redirect()->away($resource->url);
        }
        abort_if(! $resource->url, 404);
        $this->ensureResourceFileExists($resource);

        $this->assertSameOriginReferer($request, $resource);

        $student = Auth::guard('student')->user();

        DocumentAccessLog::create([
            'subject_resource_id' => $resource->id,
            'student_id' => $student->id,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        $extension = strtolower(pathinfo($resource->url, PATHINFO_EXTENSION));
        $contentType = match ($extension) {
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'application/octet-stream',
        };

        // PDFs and images get rendered through the in-page watermarked canvas viewer, so only
        // they're safe to serve as a bare stream; other office formats have no such viewer
        // and must still open their native app, which needs a normal inline/download response.
        $headers = [
            'Content-Type' => $contentType,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($extension !== 'pdf' && ! $resource->isImage()) {
            $filename = $resource->original_filename ?: basename($resource->url);
            $headers['Content-Disposition'] = 'inline; filename="'.$filename.'"';
        }

        return response(Storage::disk('protected_videos')->get($resource->url), 200, $headers);
    }

    /**
     * Resolves an external link (YouTube, Zoom, ...) only after the same
     * auth+enrollment check every other resource goes through, and only over
     * an authenticated fetch — never as a plain <a href> in the page's static
     * HTML. That alone stops the trivial "view source / right-click copy
     * link" path for pulling a paid link out and forwarding it to someone
     * who never registered; it can't stop a determined user from reading the
     * URL out of the network tab once they're legitimately viewing it, same
     * boundary as everywhere else in this system.
     */
    public function link(Request $request, SubjectResource $resource)
    {
        $this->authorizeAccess($resource);

        abort_unless($resource->isExternalLink(), 404);

        return response()->json([
            'url' => $resource->url,
            'embed_url' => $this->toYoutubeEmbed($resource->url),
        ]);
    }

    /**
     * Downloads the original resource file if allowed by the admin.
     */
    public function download(Request $request, SubjectResource $resource)
    {
        $this->authorizeAccess($resource);

        if (! $resource->allow_download) {
            app(StudentAccessDenialService::class)->deny(
                StudentAccessError::DL_FORBIDDEN,
                'غير مسموح بالتحميل.',
                Auth::guard('student')->user(),
                $resource
            );
        }

        if ($resource->isExternalLink()) {
            return redirect()->away($resource->url);
        }

        abort_unless($resource->url, 404);
        $this->ensureResourceFileExists($resource, needsOriginal: true);

        return Storage::disk('protected_videos')->download(
            $resource->url,
            $resource->original_filename ?: basename($resource->url)
        );
    }

    /**
     * Shared by MP4 stream, every HLS request, and heartbeat: gate, referer,
     * live session, expiry, and device binding. last_seen is throttled to 10s
     * and skipped for media segments (those hit every 4s on a weak link).
     *
     * Segment requests ($touchLastSeen = false) reuse a short file-cache hit so
     * Hostinger shared PHP does not re-run enrollment + session SQL every 4s.
     */
    private function assertPlayableSession(Request $request, SubjectResource $resource, bool $touchLastSeen = true): VideoAccessLog
    {
        $student = Auth::guard('student')->user();
        $token = (string) $request->query('st');
        $deviceId = StudentDeviceLock::read($request);

        if (! $touchLastSeen && $student && $token !== '') {
            $cachedId = Cache::store('file')->get(
                $this->playSessionCacheKey((int) $student->id, (int) $resource->id, $token, (string) $deviceId)
            );
            if (is_numeric($cachedId) && (int) $cachedId > 0) {
                $cached = new VideoAccessLog;
                $cached->id = (int) $cachedId;
                $cached->exists = true;

                return $cached;
            }
        }

        $this->authorizeAccess($resource);

        abort_unless($resource->isVideo() && $resource->url, 404);

        $this->assertSameOriginReferer($request, $resource);

        $denials = app(StudentAccessDenialService::class);

        $log = VideoAccessLog::where('student_id', $student->id)
            ->where('session_token', $token)
            ->whereNull('ended_at')
            ->first();

        if (! $log) {
            $denials->deny(
                StudentAccessError::SES_CLOSED,
                'انتهت هذه الجلسة — على الأرجح تم تشغيل الفيديو من جهاز آخر أو انتهت صلاحية الرابط.',
                $student,
                $resource
            );
        }

        if ($log->isExpired()) {
            $log->update(['ended_at' => now()]);
            $denials->deny(
                StudentAccessError::SES_EXPIRED,
                'انتهت صلاحية رابط التشغيل حسب مدة الفيديو — أعد فتح الدرس.',
                $student,
                $resource
            );
        }

        if ($log->device_id && $log->device_id !== $deviceId) {
            $denials->deny(
                StudentAccessError::DEV_SESSION_MISMATCH,
                'رابط التشغيل مربوط بجهاز آخر ولا يمكن استخدامه هنا.',
                $student,
                $resource
            );
        }

        if ($request->routeIs('telegram.*')
            && $log->ip_address
            && $request->ip()
            && $log->ip_address !== $request->ip()
        ) {
            $denials->deny(
                StudentAccessError::DEV_SESSION_MISMATCH,
                'رابط التشغيل مربوط بشبكة أخرى ولا يمكن استخدامه هنا.',
                $student,
                $resource
            );
        }

        if ($touchLastSeen && (! $log->last_seen_at || $log->last_seen_at->diffInSeconds(now()) >= 10)) {
            $log->update(['last_seen_at' => now()]);
        }

        if (! $touchLastSeen && $student && $token !== '') {
            Cache::store('file')->put(
                $this->playSessionCacheKey((int) $student->id, (int) $resource->id, $token, (string) $deviceId),
                (int) $log->id,
                self::SEGMENT_AUTH_CACHE_SECONDS
            );
        }

        return $log;
    }

    private function playSessionCacheKey(int $studentId, int $resourceId, string $token, string $deviceId): string
    {
        return 'vid.segauth.'.hash('sha256', $studentId.'|'.$resourceId.'|'.$token.'|'.$deviceId);
    }

    private function assertHlsReady(SubjectResource $resource): void
    {
        abort_unless($resource->hasHls(), 409, 'الفيديو غير جاهز للعرض بعد.');
    }

    private function assertRendition(string $rendition): string
    {
        $allowed = app(HlsArtifactStore::class)->paths()->allowedRenditions();
        abort_unless(in_array($rendition, $allowed, true), 404);

        return $rendition;
    }

    /**
     * Media GETs must not rewrite the logged-in session. Heartbeat still does.
     */
    private function keepSessionReadOnly(Request $request): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $session = $request->session();
        $inner = $session->getHandler();
        if ($inner instanceof ReadOnlySessionHandler) {
            return;
        }

        $session->setHandler(new ReadOnlySessionHandler($inner));
        // StartSession writes during middleware terminate, before this callback.
        // Restore afterwards so the next request in the same process still persists.
        app()->terminating(function () use ($session, $inner) {
            if ($session->getHandler() instanceof ReadOnlySessionHandler) {
                $session->setHandler($inner);
            }
        });
    }

    private function serveProtectedFile(string $relative, string $contentType, string $cacheControl, bool $allowAccel = true): Response
    {
        return app(ProtectedMediaSender::class)->send($relative, $contentType, $cacheControl, $allowAccel);
    }

    private function safeRelative(string $relative): string
    {
        return app(ProtectedMediaSender::class)->safeRelative($relative);
    }

    private function videoRoutePrefix(Request $request): string
    {
        return $request->routeIs('telegram.*') ? 'telegram' : 'student';
    }

    private function playQuery(Request $request, string $sessionToken): string
    {
        $query = 'st='.$sessionToken;
        $playToken = app(TelegramSignedToken::class)->rawFromRequest($request);
        if ($playToken !== '') {
            $query .= '&t='.rawurlencode($playToken);
        }

        return '?'.$query;
    }

    private function canSaveOffline(Request $request, $student, SubjectResource $resource, bool $useHls, string $routePrefix): bool
    {
        if (! $useHls || ! $this->studentMaySaveOffline($student, $resource)) {
            return false;
        }

        if ($routePrefix === 'telegram') {
            return false;
        }

        if ($request->session()->get('telegram_external')) {
            return app(TelegramSettings::class)->allowDownload() && $resource->allow_download;
        }

        return true;
    }

    /**
     * Paid students may cache encrypted HLS segments inside the portal
     * (never as a downloadable MP4). Pending registrations can still watch.
     */
    private function studentMaySaveOffline($student, SubjectResource $resource): bool
    {
        if (! $student || ! $resource->subject_id) {
            return false;
        }

        return Registration::query()
            ->where('student_id', $student->id)
            ->where('subject_id', $resource->subject_id)
            ->whereIn('status', ['partially_paid', 'fully_paid'])
            ->exists();
    }

    /**
     * Empty Referer is allowed (Safari ITP, in-app browsers, privacy settings).
     * Only a Referer whose host is a different site is rejected.
     */
    private function assertSameOriginReferer(Request $request, SubjectResource $resource): void
    {
        $referer = trim((string) $request->headers->get('referer'));
        if ($referer === '') {
            return;
        }

        $refererHost = strtolower((string) (parse_url($referer, PHP_URL_HOST) ?: ''));
        if ($refererHost === '') {
            return;
        }

        $requestHost = $this->normalizedHost((string) $request->getHost());
        $appHost = $this->normalizedHost((string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: ''));
        $refererHost = $this->normalizedHost($refererHost);

        if ($refererHost === $requestHost || ($appHost !== '' && $refererHost === $appHost)) {
            return;
        }

        if (str_ends_with($refererHost, 'telegram.org') || $refererHost === 't.me') {
            return;
        }

        app(StudentAccessDenialService::class)->deny(
            StudentAccessError::REF_FOREIGN,
            'لا يمكن تشغيل هذا الملف من خارج المنصة.',
            Auth::guard('student')->user(),
            $resource,
            'referer='.$referer
        );
    }

    private function normalizedHost(string $host): string
    {
        $host = strtolower($host);
        if (str_starts_with($host, 'www.')) {
            return substr($host, 4);
        }

        return $host;
    }

    private function toYoutubeEmbed(string $url): ?string
    {
        if (preg_match('#youtu\.be/([A-Za-z0-9_-]{6,})#i', $url, $m)
            || preg_match('#youtube\.com/watch\?v=([A-Za-z0-9_-]{6,})#i', $url, $m)
            || preg_match('#youtube\.com/embed/([A-Za-z0-9_-]{6,})#i', $url, $m)
            || preg_match('#youtube\.com/shorts/([A-Za-z0-9_-]{6,})#i', $url, $m)
        ) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1]
                .'?rel=0&modestbranding=1&iv_load_policy=3&playsinline=1';
        }

        return null;
    }
}
