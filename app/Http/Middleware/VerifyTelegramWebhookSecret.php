<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTelegramWebhookSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('telegram.webhook_secret');
        if ($expected === '') {
            abort(403, 'Telegram webhook is not configured.');
        }

        $provided = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');
        if ($provided === '' || ! hash_equals($expected, $provided)) {
            abort(403, 'Unauthorized webhook.');
        }

        return $next($request);
    }
}
