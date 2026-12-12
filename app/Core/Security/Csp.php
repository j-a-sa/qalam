<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Cache\PageCache;
use Illuminate\Http\Request;
use Throwable;

/**
 * The site's Content Security Policy. Scripts run only when they carry this request's nonce (themes,
 * Qalam and plugin hook output add it); anything injected into a page without it is blocked or reported.
 *
 * Pages a visitor gets from the page cache share one nonce until the cache is next cleared, so the
 * cached HTML and its stored header always agree. Signed-in pages get a new nonce on every request.
 */
final class Csp
{
    public const REPORT_PATH = 'qalam/csp-report';

    private static ?string $nonce = null;

    public static function nonce(): string
    {
        return self::$nonce ??= self::make();
    }

    public static function reset(): void
    {
        self::$nonce = null;
    }

    public static function mode(): string
    {
        try {
            return (string) SecurityConfig::get('csp');
        } catch (Throwable) {
            return 'off';
        }
    }

    /** The front end gets the nonce policy; the admin, installer and API keep the baseline policy. */
    public static function applies(Request $request): bool
    {
        if (self::mode() === 'off' || ! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return false;
        }

        return ! $request->is('admin', 'admin/*', 'livewire*', 'api/*', 'install', 'install/*', 'qalam/*', 'filament/*', 'storage/*');
    }

    public static function policy(): string
    {
        $config = SecurityConfig::get();
        $nonce = self::nonce();
        $directives = [
            "script-src 'nonce-{$nonce}' 'strict-dynamic' https: 'unsafe-inline'",
            "object-src 'none'",
            "base-uri 'self'",
            'frame-ancestors '.($config['frame'] === 'DENY' ? "'none'" : "'self'"),
        ];

        if ($config['csp_extra'] !== '') {
            $directives[] = rtrim($config['csp_extra'], '; ');
        }

        if ($config['csp'] === 'report') {
            $directives[] = 'report-uri '.url(self::REPORT_PATH);
        }

        return implode('; ', $directives);
    }

    public static function headerName(): string
    {
        return self::mode() === 'enforce' ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';
    }

    /** Adds this request's nonce to every <script> tag in trusted HTML (theme hook output, site code) that lacks one. */
    public static function addNonce(string $html): string
    {
        if ($html === '' || stripos($html, '<script') === false || self::mode() === 'off') {
            return $html;
        }

        $nonce = self::nonce();

        return (string) preg_replace_callback('/<script\b(?![^>]*\snonce=)([^>]*)>/i', fn (array $m) => '<script nonce="'.$nonce.'"'.$m[1].'>', $html);
    }

    private static function make(): string
    {
        try {
            $shared = ! auth()->check() && app()->bound('request') && request()->isMethod('GET');

            return self::encode($shared
                ? hash_hmac('sha256', 'csp:'.app(PageCache::class)->epoch(), (string) config('app.key'), true)
                : random_bytes(18));
        } catch (Throwable) {
            return self::encode(random_bytes(18));
        }
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode(substr($bytes, 0, 18)), '+/', '-_'), '=');
    }
}
