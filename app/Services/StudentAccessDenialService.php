<?php

namespace App\Services;

use App\Exceptions\StudentAccessDeniedException;
use App\Models\Student;
use App\Models\StudentAccessDenial;
use App\Models\SubjectResource;
use Illuminate\Http\Request;

class StudentAccessDenialService
{
    /**
     * Persist the refusal then abort the request as 403 with a stable code.
     *
     * @return never
     */
    public function deny(
        string $code,
        string $message,
        Student|int|null $student = null,
        SubjectResource|int|null $resource = null,
        ?string $detail = null,
        ?Request $request = null
    ): never {
        $request ??= request();
        $studentId = $student instanceof Student ? (int) $student->id : ($student ? (int) $student : null);
        $resourceId = $resource instanceof SubjectResource ? (int) $resource->id : ($resource ? (int) $resource : null);

        if (! $studentId) {
            $auth = $request?->user('student');
            $studentId = $auth ? (int) $auth->id : null;
        }

        StudentAccessDenial::create([
            'student_id' => $studentId,
            'subject_resource_id' => $resourceId,
            'code' => $code,
            'message' => $message,
            'detail' => $detail,
            'path' => $request ? substr($request->path(), 0, 255) : null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? substr((string) $request->userAgent(), 0, 255) : null,
        ]);

        throw new StudentAccessDeniedException(
            $code,
            $message.' ('.$code.')',
            $studentId,
            $resourceId,
            $detail
        );
    }
}
