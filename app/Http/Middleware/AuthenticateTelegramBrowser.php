<?php

namespace App\Http\Middleware;

use App\Models\SubjectResource;
use App\Models\TelegramAccount;
use App\Services\Telegram\TelegramSignedToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateTelegramBrowser
{
    public const SESSION_KEY = 'telegram_browser';

    public function handle(Request $request, Closure $next): Response
    {
        $parsed = $this->payload($request);
        if (! $parsed) {
            return $this->deny($request, 'انتهت صلاحية رابط التشغيل. اطلب الرابط من جديد عبر البوت.');
        }

        $resource = $request->route('resource');
        if ($resource instanceof SubjectResource && (int) $resource->id !== (int) $parsed['rid']) {
            return $this->deny($request, 'رابط التشغيل لا يطابق هذا المرفق.');
        }

        $student = Auth::guard('student')->user();
        if (! $student) {
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('student.login');
        }

        if ((int) $student->id !== (int) $parsed['sid']) {
            return $this->deny($request, 'هذا الرابط مربوط بحساب طالب آخر. سجّل الدخول بالحساب الصحيح.');
        }

        $linked = TelegramAccount::query()
            ->where('telegram_chat_id', (int) $parsed['cid'])
            ->where('student_id', (int) $student->id)
            ->exists();

        if (! $linked) {
            return $this->deny($request, 'الحساب غير مربوط ببوت تيليجرام.');
        }

        $request->session()->put(self::SESSION_KEY, $parsed);
        $request->session()->put('telegram_external', true);

        return $next($request);
    }

    /**
     * @return array{sid:int,cid:int,rid:int,p:string,exp:int}|null
     */
    private function payload(Request $request): ?array
    {
        $fromQuery = app(TelegramSignedToken::class)->parse($request->query('t'));
        if ($fromQuery && ($fromQuery['p'] ?? '') === 'browser') {
            return $fromQuery;
        }

        $stored = $request->session()->get(self::SESSION_KEY);
        if (is_array($stored) && ($stored['p'] ?? '') === 'browser' && (int) ($stored['exp'] ?? 0) >= now()->timestamp) {
            return $stored;
        }

        return null;
    }

    private function deny(Request $request, string $message): Response
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'message' => $message], 403);
        }

        return response()->view('telegram.denied', ['message' => $message], 403);
    }
}
