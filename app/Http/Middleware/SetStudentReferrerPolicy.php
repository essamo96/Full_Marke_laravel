<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Same-origin navigations keep a Referer so the stream/file lock can tell
 * an in-app playback from a hotlink. Empty Referer is still accepted; only
 * a Referer from another host is rejected. `no-referrer` would hide both.
 */
class SetStudentReferrerPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        return $response;
    }
}
