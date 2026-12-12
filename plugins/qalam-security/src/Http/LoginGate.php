<?php

namespace QalamSecurity\Http;

use App\Core\Content\ReservedSlugs;
use App\Models\Post;
use Closure;
use Illuminate\Http\Request;
use QalamSecurity\Config;
use Symfony\Component\HttpFoundation\Response;

/**
 * Custom sign-in address: with a login address set, the dashboard sign-in and "forgot password"
 * pages answer 404 until the browser has opened /{address}, which leaves a 12-hour cookie and
 * sends it on to the sign-in page. Signed-in staff and password-reset links are not affected.
 * The cookie holds an HMAC of the address, so changing the address closes old cookies.
 */
class LoginGate
{
    public const COOKIE = 'qalam_login_gate';

    public const GATED = ['admin/login', 'admin/password-reset/request'];

    public const MINUTES = 720;

    public function handle(Request $request, Closure $next): Response
    {
        $slug = self::slug();

        if ($slug === '') {
            return $next($request);
        }

        $path = mb_strtolower(trim(rawurldecode($request->getPathInfo()), '/'));

        if ($path === $slug && $request->isMethodSafe()) {
            return redirect()->to(url('/admin/login'))
                ->withCookie(cookie(self::COOKIE, self::token($slug), self::MINUTES, '/', null, $request->isSecure(), true, false, 'lax'))
                ->setPrivate();
        }

        if (in_array($path, self::GATED, true) && ! hash_equals(self::token($slug), (string) $request->cookies->get(self::COOKIE, ''))) {
            abort(404);
        }

        return $next($request);
    }

    public static function slug(): string
    {
        if (config('qalam.demo.enabled')) {
            return '';
        }

        return mb_strtolower(trim((string) Config::get()['login_slug'], " /\t\n\r\0\x0B"));
    }

    public static function url(string $slug): string
    {
        return url('/'.$slug);
    }

    /** Null when the address can be used, otherwise the translation key of the reason. */
    public static function invalid(string $slug): ?string
    {
        if ($slug === '') {
            return null;
        }

        if (preg_match('/^[a-z0-9][a-z0-9-]{3,39}$/', $slug) !== 1) {
            return 'login_slug_format';
        }

        if (in_array($slug, ['login', 'signin', 'sign-in', 'dashboard', 'wp-admin', 'wp-login', 'administrator', 'members'], true) || ReservedSlugs::isReserved($slug) || Post::withTrashed()->where('slug', $slug)->exists()) {
            return 'login_slug_taken';
        }

        return null;
    }

    private static function token(string $slug): string
    {
        return hash_hmac('sha256', 'qalam-login-gate|'.$slug, (string) config('app.key'));
    }
}
