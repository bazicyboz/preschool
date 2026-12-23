<?php

namespace App\Support\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request an id (kept from a valid X-Request-Id header or newly
 * generated), returns it on the response and sets the locale from
 * Accept-Language (en or ar).
 */
class RequestContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = (string) $request->headers->get('X-Request-Id', '');
        $requestId = preg_match('/^[A-Za-z0-9._-]{8,64}$/', $incoming) ? $incoming : (string) Str::uuid();
        $request->attributes->set('request_id', $requestId);

        $locale = $request->getPreferredLanguage(['en', 'ar']) ?? 'en';
        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);
        $response->headers->set('Content-Language', $locale);

        return $response;
    }
}
