<?php

namespace App\Http\Middleware;

use App\Services\Telegram\TelegramDeviceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckTelegramDevice
{
    public function __construct(private readonly TelegramDeviceService $devices) {}

    public function handle(Request $request, Closure $next): Response
    {
        $student = Auth::guard('student')->user();
        if (! $student) {
            return $next($request);
        }

        $name = (string) $request->route()?->getName();
        if ($this->isEntryPage($name)) {
            return $next($request);
        }

        $result = $name === 'telegram.device.bind' || $name === 'telegram.browser.bind'
            ? $this->devices->assertOrClaim($request, $student)
            : $this->devices->assertSession($request, $student);

        if ($result['ok']) {
            return $next($request);
        }

        if ($request->hasSession()) {
            $request->session()->forget(TelegramDeviceService::SESSION_HASH);
        }

        if ($request->expectsJson() || $request->ajax() || $request->isMethod('POST')) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
                'data' => null,
                'error_code' => $result['error_code'],
            ], 403);
        }

        return response()->view('telegram.denied', ['message' => $result['message']], 403);
    }

    private function isEntryPage(string $name): bool
    {
        return in_array($name, [
            'telegram.watch',
            'telegram.file-view',
            'telegram.player',
            'telegram.attachment',
            'telegram.web',
            'telegram.browser',
            'telegram.probe',
            'telegram.browser.probe',
            'telegram.session.ping',
            'telegram.browser.session',
        ], true);
    }
}
