<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser hardening headers on every response: content security policy,
 * no sniffing or framing by other sites, a strict referrer, camera only for
 * this site (the POS scanner), and HSTS over HTTPS in production.
 *
 * Policies live in config/security.php.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! config('security.headers.enabled')) {
            return $response;
        }

        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff', false);
        $headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=(), usb=()', false);
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin', false);

        if (app()->isProduction() && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', (string) config('security.headers.hsts'), false);
        }

        if (! $headers->has('Content-Security-Policy') && ! $headers->has('Content-Security-Policy-Report-Only')) {
            $headers->set(
                config('security.headers.csp_report_only') ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy',
                $this->policy($request),
            );
        }

        return $response;
    }

    private function policy(Request $request): string
    {
        /** @var array<string, list<string>> $directives */
        $directives = config('security.headers.csp', []);

        foreach ((array) config('security.headers.csp_paths', []) as $pattern => $extra) {
            if ($request->is($pattern)) {
                $directives = array_merge_recursive($directives, $extra);
            }
        }

        $directives = array_merge_recursive($directives, $this->viteDevSources());

        return collect($directives)
            ->map(fn (array $sources, string $directive): string => trim($directive.' '.implode(' ', array_unique($sources))))
            ->implode('; ');
    }

    /**
     * Sources for the Vite dev server while `npm run dev` runs (never in
     * production). vite.config.js pins it to 127.0.0.1, which CSP can name.
     *
     * @return array<string, list<string>>
     */
    private function viteDevSources(): array
    {
        if (app()->isProduction() || ! Vite::isRunningHot()) {
            return [];
        }

        $origin = trim((string) file_get_contents(Vite::hotFile()));

        if ($origin === '') {
            return [];
        }

        return [
            'script-src' => [$origin],
            'style-src' => [$origin],
            'img-src' => [$origin],
            'font-src' => [$origin],
            'connect-src' => [$origin, (string) preg_replace('/^http/', 'ws', $origin)],
        ];
    }
}
