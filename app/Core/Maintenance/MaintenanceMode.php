<?php

declare(strict_types=1);

namespace App\Core\Maintenance;

use App\Core\Settings\Settings;
use App\Installer\Installer;
use App\Models\User;
use App\Plugins\Hooks;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Site-wide maintenance / coming-soon mode (absorbed from the qalam-redirect-maintenance plugin).
 *
 * Everything lives in the `maintenance` settings group:
 *   mode           off | maintenance | coming_soon
 *   title, message per-locale arrays, e.g. ['ar' => '…', 'en' => '…'] (empty → built-in text)
 *   launch_at      "Y-m-d H:i" in the site time zone: coming-soon countdown / expected end of maintenance
 *   auto_off       switch coming-soon off automatically once launch_at has passed
 *   retry_after    minutes sent in Retry-After for maintenance when no future launch_at is set
 *   background     optional colour override (empty → the active theme's primary colour)
 *   contact        optional e-mail or phone
 *   allowed_ips    one IP or CIDR range per line
 *   bypass_token   secret of the private preview link (rotate to revoke every preview cookie)
 *   auto, auto_reason, auto_at   set while core switched maintenance on by itself (updates, migrations)
 */
class MaintenanceMode
{
    public const MODES = ['off', 'maintenance', 'coming_soon'];

    public const COOKIE = 'qalam_maintenance_session';

    public const QUERY = 'preview';

    public const HEALTH_HEADER = 'X-Qalam-Health';

    private const HEALTH_TOKEN_KEY = 'qalam.update_health_token';

    /** An automatic switch older than this is treated as a crashed update and ignored. */
    public const AUTO_STALE_MINUTES = 60;

    public const AUTO_RETRY_SECONDS = 120;

    public function __construct(private readonly Settings $settings) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->settings->get('maintenance.'.$key, $default);
    }

    /** The stored mode, ignoring launch dates and stale automatic switches. */
    public function storedMode(): string
    {
        $mode = (string) $this->get('mode', 'off');

        return in_array($mode, self::MODES, true) ? $mode : 'off';
    }

    /** The mode visitors currently get. */
    public function mode(): string
    {
        $mode = $this->storedMode();

        if ($mode === 'coming_soon' && $this->get('auto_off', true) && ($launch = $this->launchAt()) && $launch->isPast()) {
            return 'off';
        }

        if ($mode !== 'off' && $this->isAutomatic() && $this->autoIsStale()) {
            return 'off';
        }

        return $mode;
    }

    public function isActive(): bool
    {
        return $this->mode() !== 'off';
    }

    public function isAutomatic(): bool
    {
        return (bool) $this->get('auto', false);
    }

    public function launchAt(): ?Carbon
    {
        $value = trim((string) $this->get('launch_at', ''));

        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value, $this->timezone());
        } catch (Throwable) {
            return null;
        }
    }

    public function timezone(): string
    {
        return (string) $this->settings->get('datetime.timezone', 'Asia/Riyadh');
    }

    /** Seconds for the Retry-After header of a 503. */
    public function retryAfter(): int
    {
        if ($this->isAutomatic()) {
            return self::AUTO_RETRY_SECONDS;
        }

        $launch = $this->launchAt();

        if ($launch && $launch->isFuture()) {
            return max(60, (int) ceil(now()->diffInSeconds($launch, true)));
        }

        return max(1, (int) $this->get('retry_after', 60)) * 60;
    }

    /** Locales the title / message can be written in: the site's languages when it is multilingual, else ar + en. */
    public static function locales(): array
    {
        $all = (array) config('qalam.locales');

        try {
            if (Locales::multilingual()) {
                return Locales::enabled();
            }
        } catch (Throwable) {
        }

        return array_values(array_intersect(['ar', 'en'], array_keys($all))) ?: ['ar', 'en'];
    }

    public function text(string $field, string $locale, string $mode): string
    {
        $value = $this->get($field, []);
        $value = is_array($value) ? ($value[$locale] ?? '') : (string) $value;

        return trim((string) $value) !== '' ? trim((string) $value) : (string) __("maintenance.page.{$mode}_{$field}", [], $locale);
    }

    public function token(): string
    {
        return trim((string) $this->get('bypass_token', ''));
    }

    public function ensureToken(): string
    {
        $token = $this->token();

        if ($token === '') {
            $token = $this->rotateToken();
        }

        return $token;
    }

    /** A new preview token: every preview link and cookie handed out before stops working. */
    public function rotateToken(): string
    {
        $token = Str::random(32);
        $this->settings->set('maintenance.bypass_token', $token);

        return $token;
    }

    public function previewUrl(): string
    {
        return url('/').'/?'.self::QUERY.'='.urlencode($this->ensureToken());
    }

    /** The cookie value proving a valid preview link was opened: signed with the app key, tied to the current token. */
    public function cookieValue(?string $token = null): string
    {
        return hash_hmac('sha256', 'qalam-maintenance|'.($token ?? $this->token()), (string) config('app.key'));
    }

    public function hasValidCookie(Request $request): bool
    {
        $cookie = $request->cookies->get(self::COOKIE, '');
        $cookie = is_string($cookie) ? $cookie : '';

        return $this->token() !== '' && $cookie !== '' && hash_equals($this->cookieValue(), $cookie);
    }

    /** A one-off secret for the update health check (SmokeTest), so its requests get past maintenance mode. */
    public static function issueHealthToken(): string
    {
        $token = \Illuminate\Support\Str::random(40);
        \Illuminate\Support\Facades\Cache::put(self::HEALTH_TOKEN_KEY, $token, now()->addMinutes(10));

        return $token;
    }

    public static function forgetHealthToken(): void
    {
        \Illuminate\Support\Facades\Cache::forget(self::HEALTH_TOKEN_KEY);
    }

    public function healthCheck(Request $request): bool
    {
        $token = \Illuminate\Support\Facades\Cache::get(self::HEALTH_TOKEN_KEY);
        $candidate = $request->headers->get(self::HEALTH_HEADER);

        return is_string($token) && $token !== '' && is_string($candidate) && hash_equals($token, $candidate);
    }

    public function tokenMatches(?string $candidate): bool
    {
        $token = $this->token();

        return $token !== '' && is_string($candidate) && $candidate !== '' && hash_equals($token, $candidate);
    }

    public function allowedIps(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r?\n|,/', (string) $this->get('allowed_ips', '')) ?: [])));
    }

    public function ipAllowed(?string $ip): bool
    {
        $allowed = $this->allowedIps();

        if ($ip === null || $ip === '' || $allowed === []) {
            return false;
        }

        try {
            return IpUtils::checkIp($ip, $allowed);
        } catch (Throwable) {
            return in_array($ip, $allowed, true);
        }
    }

    /** Anyone who may open the admin panel sees the real site. */
    public function userBypasses(?User $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        try {
            return $user->canAccessPanel(\Filament\Facades\Filament::getPanel('admin'));
        } catch (Throwable) {
            return $user->can('access admin');
        }
    }

    /** Paths that are never blocked inside the frontend routes: static assets and the signed draft preview. */
    public static function alwaysPasses(Request $request): bool
    {
        return $request->is(
            'themes/*', 'uploads/*', 'build/*', 'qalam-admin/*', 'css/*', 'js/*', 'fonts/*', 'brand/*', 'vendor/*', 'storage/*',
            'favicon.ico', 'apple-touch-icon.png', 'qalam-preview', 'up',
        );
    }

    /**
     * Switch maintenance on for a core task (update, plugin install, migration) unless the admin
     * already chose a mode. Returns true when this call switched it on, i.e. the caller must switch it off.
     */
    public function autoEnable(string $reason): bool
    {
        try {
            if (! Installer::isInstalled()) {
                return false;
            }

            // A mode the admin set (or a live automatic one from an outer task) wins; only a stale
            // automatic switch left behind by a crashed task may be taken over.
            if ($this->storedMode() !== 'off' && ! ($this->isAutomatic() && $this->autoIsStale())) {
                return false;
            }

            $this->settings->setMany([
                'maintenance.mode' => 'maintenance',
                'maintenance.auto' => true,
                'maintenance.auto_reason' => $reason,
                'maintenance.auto_at' => now()->toIso8601String(),
            ]);
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        Hooks::doAction('maintenance.mode.enabled', $reason);

        return true;
    }

    /** Undo autoEnable(), but only while the mode is still the automatic one (the admin may have taken over). */
    public function autoDisable(): void
    {
        try {
            if (! $this->isAutomatic()) {
                return;
            }

            $this->settings->setMany([
                'maintenance.mode' => 'off',
                'maintenance.auto' => false,
                'maintenance.auto_reason' => null,
                'maintenance.auto_at' => null,
            ]);
        } catch (Throwable $e) {
            report($e);

            return;
        }

        Hooks::doAction('maintenance.mode.disabled');
    }

    /**
     * Run a task with maintenance switched on automatically, and off again afterwards even when it fails.
     *
     * @template T
     *
     * @param  callable(): T  $task
     * @return T
     */
    public function during(string $reason, callable $task): mixed
    {
        $enabled = $this->autoEnable($reason);

        try {
            return $task();
        } finally {
            if ($enabled) {
                $this->autoDisable();
            }
        }
    }

    private function autoIsStale(): bool
    {
        try {
            $at = $this->get('auto_at');

            return ! $at || Carbon::parse((string) $at)->lt(now()->subMinutes(self::AUTO_STALE_MINUTES));
        } catch (Throwable) {
            return true;
        }
    }
}
