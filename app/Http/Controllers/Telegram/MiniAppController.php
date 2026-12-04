<?php

namespace App\Http\Controllers\Telegram;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Student\Concerns\AuthorizesStudentResourceAccess;
use App\Models\DocumentAccessLog;
use App\Models\SubjectResource;
use App\Models\TelegramAccount;
use App\Services\Telegram\TelegramAccess;
use App\Services\Telegram\TelegramDeviceService;
use App\Services\Telegram\TelegramSessionMonitor;
use App\Services\Telegram\TelegramSettings;
use App\Services\Telegram\TelegramSignedToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class MiniAppController extends Controller
{
    use AuthorizesStudentResourceAccess;

    public function __construct(
        private readonly TelegramAccess $access,
        private readonly TelegramSettings $settings,
        private readonly TelegramSignedToken $tokens,
        private readonly TelegramDeviceService $devices,
    ) {}

    public function watch(Request $request, string $code)
    {
        return $this->present($request, $this->resourceFromToken($code, 'player'), 'mini', $code);
    }

    public function player(Request $request, SubjectResource $resource)
    {
        return $this->present($request, $resource, 'mini', $this->tokens->rawFromRequest($request));
    }

    public function browserByCode(Request $request, string $code)
    {
        return $this->present($request, $this->resourceFromToken($code, 'browser'), 'browser', $code);
    }

    public function browser(Request $request, SubjectResource $resource)
    {
        return $this->present($request, $resource, 'browser', $this->tokens->rawFromRequest($request));
    }

    public function browserProbe(): Response
    {
        return $this->probe();
    }

    public function fileView(Request $request, string $code)
    {
        return $this->present($request, $this->resourceFromToken($code, 'attachment'), 'mini', $code);
    }

    public function attachment(Request $request, SubjectResource $resource)
    {
        return $this->present($request, $resource, 'mini', $this->tokens->rawFromRequest($request));
    }

    /**
     * HTML pages may load before the fingerprint header exists. Bind the
     * first trusted device here so later file/stream requests can be gated.
     */
    public function pingSession(Request $request, TelegramSessionMonitor $sessions): JsonResponse
    {
        $student = Auth::guard('student')->user();
        abort_unless($student, 403);

        $account = TelegramAccount::query()
            ->where('student_id', $student->id)
            ->first();
        abort_unless($account, 403);

        $result = $sessions->observeMiniApp($request, $student, $account);

        return response()->json([
            'success' => true,
            'message' => 'ok',
            'data' => ['risk_level' => $result['risk_level']],
            'error_code' => $result['error_code'],
        ]);
    }

    public function bindDevice(Request $request): JsonResponse
    {
        $student = Auth::guard('student')->user();
        abort_unless($student, 403);

        $result = $this->devices->assertOrClaim($request, $student);
        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
                'data' => null,
                'error_code' => $result['error_code'],
            ], 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'تم اعتماد هذا الجهاز.',
            'data' => ['device' => $result['device']?->publicSummary()],
            'error_code' => null,
        ]);
    }

    public function file(Request $request, SubjectResource $resource): Response
    {
        $student = $this->authorizedStudent($resource);
        abort_if($resource->isVideo(), 404);

        if ($resource->isExternalLink()) {
            abort(404);
        }

        abort_if(! $resource->url, 404);
        $this->ensureResourceFileExists($resource);

        DocumentAccessLog::create([
            'subject_resource_id' => $resource->id,
            'student_id' => $student->id,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        $extension = strtolower((string) pathinfo(
            (string) ($resource->original_filename ?: $resource->url),
            PATHINFO_EXTENSION
        ));
        $contentType = match ($extension) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => $resource->mime_type ?: 'application/octet-stream',
        };

        $filename = $resource->original_filename ?: basename((string) $resource->url);
        $allowDownload = $this->settings->allowDownload() && $resource->allow_download;
        $headers = [
            'Content-Type' => $contentType,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => $allowDownload
                ? 'inline; filename="'.$filename.'"'
                : 'inline; filename="view"',
            'X-Frame-Options' => 'SAMEORIGIN',
        ];

        $absolute = Storage::disk('protected_videos')->path((string) $resource->url);

        return response()->file($absolute, $headers);
    }

    public function probe(): Response
    {
        $bytes = max(4096, min(262144, (int) config('telegram.probe_bytes', 65536)));
        $payload = random_bytes($bytes);

        return response($payload, 200, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store, no-transform, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Length' => (string) $bytes,
        ]);
    }

    /**
     * Videos and http(s) homework links use the player; uploaded PDFs/images
     * use the attachment viewer. External-browser PDFs must be served from
     * the browser route group, not the Mini App session.
     */
    private function present(Request $request, SubjectResource $resource, string $context, string $token)
    {
        if ($this->playsInPlayer($resource)) {
            $urls = $context === 'browser'
                ? [
                    'probeUrl' => $this->withPlayToken(route('telegram.browser.probe'), $token),
                    'resolveUrl' => $this->withPlayToken(route('student.resources.resolve', $resource), $token),
                    'startUrl' => $this->withPlayToken(route('student.video.start', $resource), $token),
                    'context' => 'browser',
                    'bindUrl' => $this->withPlayToken(route('telegram.browser.bind'), $token),
                    'sessionPingUrl' => $this->withPlayToken(route('telegram.browser.session'), $token),
                ]
                : [
                    'probeUrl' => $this->withPlayToken(route('telegram.probe'), $token),
                    'resolveUrl' => $this->withPlayToken(route('telegram.resources.resolve', $resource), $token),
                    'startUrl' => $this->withPlayToken(route('telegram.video.start', $resource), $token),
                    'context' => 'mini',
                    'bindUrl' => $this->withPlayToken(route('telegram.device.bind'), $token),
                    'sessionPingUrl' => $this->withPlayToken(route('telegram.session.ping'), $token),
                ];

            return $this->renderPlayer($resource, $urls);
        }

        $fileRoute = $context === 'browser' ? 'telegram.web-file' : 'telegram.file';
        $bindUrl = $context === 'browser'
            ? $this->withPlayToken(route('telegram.browser.bind'), $token)
            : $this->withPlayToken(route('telegram.device.bind'), $token);

        $sessionPingUrl = $context === 'browser'
            ? $this->withPlayToken(route('telegram.browser.session'), $token)
            : $this->withPlayToken(route('telegram.session.ping'), $token);

        return $this->renderAttachment($resource, [
            'fileUrl' => $this->withPlayToken(route($fileRoute, $resource), $token),
            'bindUrl' => $bindUrl,
            'sessionPingUrl' => $sessionPingUrl,
            'context' => $context,
        ]);
    }

    /**
     * @param  array{probeUrl: string, resolveUrl: string, startUrl: string, context: string, bindUrl: string, sessionPingUrl: string}  $urls
     */
    private function renderPlayer(SubjectResource $resource, array $urls)
    {
        $student = $this->authorizedStudent($resource);
        $payload = $this->resolveMediaPayload($resource);

        abort_unless(
            $resource->isVideo() || in_array($payload['kind'] ?? '', ['youtube', 'drive', 'external'], true),
            404
        );

        return view('telegram.player', [
            'resource' => $resource,
            'student' => $student,
            'payload' => $payload,
            'watermark' => $this->access->watermarkLabel($student),
            'probeUrl' => $urls['probeUrl'],
            'slowMbps' => (float) config('telegram.slow_mbps', 0.7),
            'fastMbps' => (float) config('telegram.fast_mbps', 2.5),
            'resolveUrl' => $urls['resolveUrl'],
            'startUrl' => $urls['startUrl'],
            'bindUrl' => $urls['bindUrl'],
            'sessionPingUrl' => $urls['sessionPingUrl'] ?? '',
            'context' => $urls['context'],
            'allowDownload' => $this->settings->allowDownload() && $resource->allow_download,
        ]);
    }

    /**
     * @param  array{fileUrl: string, bindUrl: string, context: string, sessionPingUrl?: string}  $urls
     */
    private function renderAttachment(SubjectResource $resource, array $urls)
    {
        $student = $this->authorizedStudent($resource);
        abort_if($resource->isVideo(), 404);

        $name = strtolower((string) ($resource->original_filename ?: $resource->url));
        $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        $kind = $resource->isImage() || in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)
            ? 'image'
            : ((in_array($extension, ['pdf'], true) || $resource->mime_type === 'application/pdf') ? 'pdf' : 'file');

        return view('telegram.attachment', [
            'resource' => $resource,
            'student' => $student,
            'watermark' => $this->access->watermarkLabel($student),
            'fileUrl' => $urls['fileUrl'],
            'bindUrl' => $urls['bindUrl'],
            'sessionPingUrl' => $urls['sessionPingUrl'] ?? '',
            'kind' => $kind,
        ]);
    }

    private function playsInPlayer(SubjectResource $resource): bool
    {
        return $resource->isVideo() || $resource->isExternalLink();
    }

    private function withPlayToken(string $url, string $token): string
    {
        $token = trim($token);
        if ($token === '') {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').'t='.rawurlencode($token);
    }

    private function resourceFromToken(string $code, string $purpose): SubjectResource
    {
        $parsed = $this->tokens->parse($code);
        abort_unless($parsed && $parsed['p'] === $purpose, 403, 'انتهت صلاحية رابط التشغيل. اطلب الرابط من جديد عبر البوت.');

        $resource = SubjectResource::query()->find($parsed['rid']);
        abort_unless($resource, 404);

        return $resource;
    }

    private function authorizedStudent(SubjectResource $resource)
    {
        $this->authorizeStudentResource($resource);

        $student = Auth::guard('student')->user();
        abort_unless($student, 403);

        if (! $this->access->canAccessResource($student, $resource)) {
            abort(403, 'هذا المحتوى غير متاح لحسابك.');
        }

        return $student;
    }
}
