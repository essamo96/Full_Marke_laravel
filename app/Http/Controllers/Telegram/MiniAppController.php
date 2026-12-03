<?php

namespace App\Http\Controllers\Telegram;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Student\Concerns\AuthorizesStudentResourceAccess;
use App\Models\DocumentAccessLog;
use App\Models\SubjectResource;
use App\Services\Telegram\TelegramAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class MiniAppController extends Controller
{
    use AuthorizesStudentResourceAccess;

    public function __construct(private readonly TelegramAccess $access) {}

    public function player(Request $request, SubjectResource $resource)
    {
        $student = $this->authorizedStudent($resource);
        $payload = $this->resolveMediaPayload($resource);

        abort_unless($resource->isVideo() || in_array($payload['kind'] ?? '', ['youtube', 'drive'], true), 404);

        return view('telegram.player', [
            'resource' => $resource,
            'student' => $student,
            'payload' => $payload,
            'watermark' => $this->access->watermarkLabel($student),
            'probeUrl' => route('telegram.probe'),
            'slowMbps' => (float) config('telegram.slow_mbps', 0.7),
            'fastMbps' => (float) config('telegram.fast_mbps', 2.5),
            'resolveUrl' => route('telegram.resources.resolve', $resource),
            'startUrl' => route('telegram.video.start', $resource),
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

        $headers = [
            'Content-Type' => $contentType,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="'.($resource->original_filename ?: basename((string) $resource->url)).'"',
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
