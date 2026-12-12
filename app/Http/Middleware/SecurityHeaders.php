<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Branding\Signature;
use App\Core\Security\Csp;
use App\Core\Security\SecurityConfig;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The security headers on every response, from the site's security settings: HTTPS redirect, frame
 * rules, Permissions-Policy, HSTS and the Content Security Policy (a nonce policy on the front end,
 * reported or enforced; the baseline policy elsewhere).
 */
class SecurityHeaders
{
    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Cross-Origin-Opener-Policy' => 'same-origin',
    ];

    /** Blocks plugins (Flash, Java) and a planted <base> tag from redirecting relative links. */
    public const BASELINE_CSP = "object-src 'none'; base-uri 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        Csp::reset();
        $config = $this->config();

        if ($config['force_https'] && ! $request->isSecure() && ! in_array($request->getHost(), ['localhost', '127.0.0.1'], true) && ! app()->runningUnitTests()) {
            return redirect()->to('https://'.$request->getHttpHost().$request->getRequestUri(), 301);
        }

        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        if (! $response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', $request->is('qalam-preview') ? 'SAMEORIGIN' : $config['frame']);
        }

        if (! $response->headers->has('Permissions-Policy') && $config['permissions_policy'] !== '') {
            $response->headers->set('Permissions-Policy', $config['permissions_policy']);
        }

        $this->contentSecurityPolicy($request, $response);

        if (! $response->headers->has('X-Powered-By') && app(Signature::class)->enabled()) {
            $response->headers->set('X-Powered-By', 'Qalam');
        }

        if ($config['hsts'] && $request->isSecure() && ! $response->headers->has('Strict-Transport-Security')) {
            $response->headers->set('Strict-Transport-Security', 'max-age='.$config['hsts_max_age']
                .($config['hsts_subdomains'] ? '; includeSubDomains' : '')
                .($config['hsts_subdomains'] && $config['hsts_preload'] ? '; preload' : ''));
        }

        return $response;
    }

    private function contentSecurityPolicy(Request $request, Response $response): void
    {
        if ($response->headers->has('Content-Security-Policy') || $response->headers->has('Content-Security-Policy-Report-Only')) {
            return;
        }

        $html = str_contains((string) $response->headers->get('Content-Type'), 'text/html');

        if ($html && Csp::applies($request)) {
            Vite::useCspNonce(Csp::nonce());
            $response->headers->set(Csp::headerName(), Csp::policy());

            if (Csp::mode() === 'report') {
                $response->headers->set('Content-Security-Policy', self::BASELINE_CSP);
            }

            return;
        }

        $response->headers->set('Content-Security-Policy', self::BASELINE_CSP);
    }

    private function config(): array
    {
        try {
            return SecurityConfig::get();
        } catch (Throwable) {
            return SecurityConfig::defaults();
        }
    }
}
