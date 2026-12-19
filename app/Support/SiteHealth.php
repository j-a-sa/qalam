<?php

declare(strict_types=1);

namespace App\Support;

use App\Core\System\SchedulerHeartbeat;
use App\Core\System\ServerCapabilities;
use App\Filament\Pages\MaintenanceTools\SystemInfo;
use App\Filament\Pages\SiteSettings;
use App\Filament\Pages\Updates;
use App\Models\User;
use App\Updater\UpdateService;
use Filament\Facades\Filament;
use Throwable;

/** The checks on the Site health page; the mail and scheduler ones also warn in the bell and on the dashboard. */
class SiteHealth
{
    public const OK = 'ok';

    public const WARNING = 'warning';

    public const DANGER = 'danger';

    public const BACKUP_MAX_AGE_DAYS = 7;

    public const CHECKS = ['version', 'scheduler', 'mail', 'backup', 'two_factor', 'https', 'debug', 'storage', 'php', 'plugins'];

    public const WARN_OUTSIDE = ['scheduler', 'mail'];

    /** @return list<array{key: string, status: string, label: string, detail: string, url: ?string}> */
    public function checks(?User $user = null, array $only = self::CHECKS): array
    {
        $user ??= auth()->user();
        $checks = [];

        foreach (array_intersect(self::CHECKS, $only) as $key) {
            try {
                $check = $this->{'check'.str_replace('_', '', ucwords($key, '_'))}($user);
            } catch (Throwable $e) {
                report($e);
                $check = [self::WARNING, __('health.unknown'), null];
            }

            if ($check === null) {
                continue;
            }

            [$status, $detail, $url] = $check;
            $checks[] = ['key' => $key, 'status' => $status, 'label' => __('health.checks.'.$key), 'detail' => $detail, 'url' => $url];
        }

        return $checks;
    }

    /** @return list<array{key: string, status: string, label: string, detail: string, url: ?string}> the problems worth a warning outside the Site health page */
    public function warnings(?User $user = null): array
    {
        $user ??= auth()->user();

        if (! $user?->can('settings.manage') || config('qalam.demo.enabled')) {
            return [];
        }

        return once(fn () => array_values(array_filter($this->checks($user, self::WARN_OUTSIDE), fn (array $check) => $check['status'] !== self::OK)));
    }

    public static function mailWorks(): bool
    {
        return match ((string) config('mail.default')) {
            'smtp' => filled(config('mail.mailers.smtp.host')),
            'sendmail' => ServerCapabilities::procOpenAvailable(),
            'log', 'array', '' => false,
            default => true,
        };
    }

    private function checkVersion(?User $user): array
    {
        $current = (string) config('qalam.version');
        $available = app(UpdateService::class)->available();
        $url = $user?->can('updates.manage') ? Updates::getUrl() : null;

        if ($available === null) {
            return [self::OK, __('health.version.current', ['version' => $current]), $url];
        }

        $security = ($available['security'] ?? false) === true;

        return [
            $security ? self::DANGER : self::WARNING,
            __($security ? 'health.version.security' : 'health.version.available', ['version' => (string) $available['version'], 'current' => $current]),
            $url,
        ];
    }

    private function checkScheduler(?User $user): array
    {
        $last = SchedulerHeartbeat::lastRun();
        $url = SystemInfo::canAccess() ? SystemInfo::getUrl() : null;

        if (SchedulerHeartbeat::healthy()) {
            return [self::OK, __('health.scheduler.ok', ['time' => $last?->diffForHumans()]), $url];
        }

        return [self::WARNING, $last === null ? __('health.scheduler.never') : __('health.scheduler.stale', ['time' => $last->diffForHumans()]), $url];
    }

    private function checkMail(?User $user): array
    {
        $url = SiteSettings::canAccess() ? SiteSettings::getUrl() : null;

        if (! self::mailWorks()) {
            return [self::WARNING, config('mail.default') === 'sendmail' ? __('health.mail.no_sendmail') : __('health.mail.off'), $url];
        }

        return [self::OK, __('health.mail.ok', ['mailer' => strtoupper((string) config('mail.default'))]), $url];
    }

    private function checkBackup(?User $user): array
    {
        $url = \App\Filament\Pages\BackupPage::canAccess() ? \App\Filament\Pages\BackupPage::getUrl() : null;
        $latest = \App\Core\Backup\Backups::all()[0] ?? null;

        if ($latest === null && \App\Core\Backup\BackupConfig::get()['frequency'] === 'off') {
            return [self::WARNING, __('health.backup.off'), $url];
        }

        if ($latest === null) {
            return [self::WARNING, __('health.backup.none'), $url];
        }

        $time = now()->setTimestamp((int) $latest['time']);

        return [
            $time->lessThan(now()->subDays(self::BACKUP_MAX_AGE_DAYS)) ? self::WARNING : self::OK,
            __('health.backup.last', ['time' => $time->diffForHumans()]),
            $url,
        ];
    }

    private function checkTwoFactor(?User $user): ?array
    {
        if (! $user) {
            return null;
        }

        $url = Filament::getPanel('admin')->getProfileUrl();

        return filled($user->getAppAuthenticationSecret())
            ? [self::OK, __('health.two_factor.on'), $url]
            : [self::WARNING, __('health.two_factor.off'), $url];
    }

    private function checkHttps(?User $user): array
    {
        return str_starts_with((string) config('app.url'), 'https://')
            ? [self::OK, __('health.https.on'), null]
            : [self::DANGER, __('health.https.off'), null];
    }

    private function checkDebug(?User $user): array
    {
        return config('app.debug') ? [self::DANGER, __('health.debug.on'), null] : [self::OK, __('health.debug.off'), null];
    }

    private function checkStorage(?User $user): array
    {
        $blocked = array_filter(
            [storage_path(), storage_path('app'), storage_path('framework/cache'), base_path('bootstrap/cache')],
            fn (string $path) => ! is_writable($path),
        );

        return $blocked === []
            ? [self::OK, __('health.storage.ok'), null]
            : [self::DANGER, __('health.storage.blocked', ['paths' => implode(', ', array_map(fn (string $p) => ltrim(str_replace(base_path(), '', $p), '/\\'), $blocked))]), null];
    }

    private function checkPlugins(?User $user): ?array
    {
        if (! $user?->can('plugins.manage')) {
            return null;
        }

        $broken = app(\App\Plugins\PluginManager::class)->broken();

        return $broken === []
            ? [self::OK, __('health.plugins.ok'), null]
            : [self::WARNING, __('health.plugins.broken', ['folders' => implode(', ', array_keys($broken))]), \App\Filament\Pages\Plugins\ManagePlugins::getUrl()];
    }

    private function checkPhp(?User $user): array
    {
        return version_compare(PHP_VERSION, (string) config('qalam.requirements.php'), '>=')
            ? [self::OK, __('health.php.ok', ['version' => PHP_VERSION]), null]
            : [self::DANGER, __('health.php.old', ['version' => PHP_VERSION, 'min' => (string) config('qalam.requirements.php')]), null];
    }
}
