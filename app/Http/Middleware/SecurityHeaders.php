<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline response headers every reply carries, regardless of route.
 *
 * A `Content-Security-Policy` is deliberately NOT set here. Getting it wrong
 * (missing a Vite asset origin, a simple-icons inline SVG, an Inertia page's
 * inline bootstrap data) fails silently as a blank admin panel rather than a
 * loud error, and this codebase's asset pipeline varies per deployment
 * (dev server vs. built assets, custom domains). Shipping one unverified
 * would be worse than not having one. See docs/SECURITY_MODEL.md.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        // No PromptBot-served page is meant to be framed by another origin —
        // the chat widget embeds via a script tag rendering into the host
        // page's own DOM, never via an iframe pointed at a PromptBot URL.
        if (! $response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
