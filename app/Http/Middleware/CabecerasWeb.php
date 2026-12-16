<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class CabecerasWeb
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $csp = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'";
        if ($request->routeIs('login') && config('services.recaptcha.enabled') && config('services.recaptcha.site_key')) {
            $google = 'https://www.google.com/recaptcha/';
            $csp = str_replace("script-src 'self'", "script-src 'self' {$google} https://www.gstatic.com/recaptcha/", $csp);
            $csp .= "; frame-src {$google} https://recaptcha.google.com/recaptcha/; connect-src 'self' {$google}";
        }
        $response->headers->set('Content-Security-Policy', $csp);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if ($request->isSecure() && app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        if ($request->user() || $request->routeIs('login', 'login.submit')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
