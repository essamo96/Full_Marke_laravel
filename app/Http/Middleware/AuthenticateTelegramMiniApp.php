<?php

namespace App\Http\Middleware;

use App\Models\Student;
use App\Models\SubjectResource;
use App\Models\TelegramAccount;
use App\Services\Telegram\TelegramSignedToken;
use App\Support\StudentDeviceLock;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateTelegramMiniApp
{
    public const SESSION_KEY = 'telegram_mini';

    public function handle(Request $request, Closure $next): Response
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return $this->deny($request, 'انتهت صلاحية رابط التشغيل. اطلب الرابط من جديد عبر البوت.');
        }

        Auth::guard('student')->login($student, false);

        $chatId = (int) data_get($request->session()->get(self::SESSION_KEY), 'chat_id');
        if ($chatId > 0) {
            StudentDeviceLock::remember($request, 'tg-'.$chatId);
            if (! $request->session()->has(StudentDeviceLock::LOGIN_STAMP)) {
                $request->session()->put(StudentDeviceLock::LOGIN_STAMP, now()->timestamp);
            }
        }

        return $next($request);
    }

    private function resolveStudent(Request $request): ?Student
    {
        $fromToken = $this->studentFromToken($request);
        if ($fromToken) {
            return $fromToken;
        }

        $payload = $request->session()->get(self::SESSION_KEY);
        if (! is_array($payload)) {
            return null;
        }

        $studentId = (int) ($payload['student_id'] ?? 0);
        $chatId = (int) ($payload['chat_id'] ?? 0);
        if ($studentId < 1 || $chatId < 1) {
            return null;
        }

        $linked = TelegramAccount::query()
            ->where('telegram_chat_id', $chatId)
            ->where('student_id', $studentId)
            ->exists();

        return $linked ? Student::query()->find($studentId) : null;
    }

    private function studentFromToken(Request $request): ?Student
    {
        $parsed = app(TelegramSignedToken::class)->fromRequest($request);
        if (! $parsed) {
            return null;
        }

        $resource = $request->route('resource');
        if ($resource instanceof SubjectResource && (int) $resource->id !== $parsed['rid']) {
            return null;
        }

        $expectedPurpose = match ($request->route()?->getName()) {
            'telegram.player', 'telegram.watch' => 'player',
            'telegram.attachment', 'telegram.file-view', 'telegram.file' => 'attachment',
            default => null,
        };
        if ($expectedPurpose && $parsed['p'] !== $expectedPurpose) {
            return null;
        }

        if (! $expectedPurpose && $parsed['p'] === 'browser') {
            return null;
        }

        $linked = TelegramAccount::query()
            ->where('telegram_chat_id', $parsed['cid'])
            ->where('student_id', $parsed['sid'])
            ->exists();

        if (! $linked) {
            return null;
        }

        $student = Student::query()->find($parsed['sid']);
        if (! $student) {
            return null;
        }

        $request->session()->put(self::SESSION_KEY, [
            'student_id' => $student->id,
            'chat_id' => $parsed['cid'],
        ]);

        return $student;
    }

    private function deny(Request $request, string $message): Response
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'message' => $message], 403);
        }

        return response()->view('telegram.denied', ['message' => $message], 403);
    }
}
