<?php

namespace App\Http\Controllers\Telegram;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Student\Concerns\AuthorizesStudentResourceAccess;
use App\Models\DocumentAccessLog;
use App\Models\SubjectResource;
use App\Services\Telegram\TelegramAccess;
use App\Services\Telegram\TelegramSettings;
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
    ) {}

    public function player(Request $request, SubjectResource $resource)
    {
        return $this->renderPlayer($resource, [
            'probeUrl' => route('telegram.probe'),
            'resolveUrl' => route('telegram.resources.resolve', $resource),
            'startUrl' => route('telegram.video.start', $resource),
            'context' => 'mini',
        ]);
    }

    public function browser(Request $request, SubjectResource $resource)
    {
        return $this->renderPlayer($resource, [
            'probeUrl' => route('telegram.browser.probe'),
            'resolveUrl' => route('student.resources.resolve', $resource),
            'startUrl' => route('student.video.start', $resource),
            'context' => 'browser',
        ]);
    }

    public function browserProbe(): Response
    {
        return $this->probe();
    }

    /**
     * @param  array{probeUrl: string, resolveUrl: string, startUrl: string, context: string}  $urls
     */
    private function renderPlayer(SubjectResource $resource, array $urls)
    {
        $student = $this->authorizedStudent($resource);
        $payload = $this->resolveMediaPayload($resource);

        abort_unless($resource->isVideo() || in_array($payload['kind'] ?? '', ['youtube', 'drive'], true), 404);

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
            'context' => $urls['context'],
            'allowDownload' => $this->settings->allowDownload() && $resource->allow_download,
        ]);
    }

    public function attachment(Request $request, SubjectResource $resource)
    {
        $student = $this->authorizedStudent($resource);
        abort_if($resource->isVideo(), 404);

        $fileUrl = route('telegram.file', $resource);
        $kind = $resource->isImage() ? 'image' : (strtolower((string) pathinfo((string) $resource->url, PATHINFO_EXTENSION)) === 'pdf' ? 'pdf' : 'file');

        return view('telegram.attachment', [
            'resource' => $resource,
            'student' => $student,
            'watermark' => $this->access->watermarkLabel($student),
            'fileUrl' => $fileUrl,
            'kind' => $kind,
        ]);
    }

    public function file(Request $request, SubjectResource $resource): Response
    {
        $student = $this->authorizedStudent($resource);
        abort_if($resource->isVideo(), 404);

        if ($resource->isExternalLink()) {
            abort(403, 'الروابط الخارجية تُفتح من بوابة الطالب بعد تسجيل الدخول.');
        }

        abort_if(! $resource->url, 404);
        $this->ensureResourceFileExists($resource);

        DocumentAccessLog::create([
            'subject_resource_id' => $resource->id,
            'student_id' => $student->id,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        $extension = strtolower((string) pathinfo($resource->url, PATHINFO_EXTENSION));
        $contentType = match ($extension) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'application/octet-stream',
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

        return response(Storage::disk('protected_videos')->get($resource->url), 200, $headers);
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
