<?php

namespace WPLekhak\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use WPLekhak\Laravel\Signature;

/** Only signed requests from WPLekhak (shared secret, at most 5 minutes old) get through. */
class VerifySignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = config('wplekhak.allowed_ips', []);
        if (! empty($allowed) && ! in_array($request->ip(), $allowed, true)) {
            return response()->json(['message' => 'This IP address is not allowed.'], 403);
        }

        $secret = (string) config('wplekhak.secret');
        if ($secret === '') {
            return response()->json(['message' => 'WPLEKHAK_SECRET is not set on this site. Run php artisan wplekhak:install.'], 500);
        }

        [$legacyTimestamp, $legacySignature] = Signature::LEGACY_HEADERS;
        $valid = Signature::verify(
            $secret,
            (int) ($request->header(Signature::HEADER_TIMESTAMP) ?? $request->header($legacyTimestamp)),
            $request->getContent(),
            (string) ($request->header(Signature::HEADER_SIGNATURE) ?? $request->header($legacySignature)),
            (int) config('wplekhak.max_clock_skew', 300),
        );

        if (! $valid) {
            return response()->json(['message' => 'The signature is wrong or too old. Check that the secret matches WPLekhak and the server clock is right.'], 401);
        }

        return $next($request);
    }
}
