<?php

namespace QalamSecurity;

use App\Filament\Support\AdminHubs;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Support\Facades\Event;
use QalamSecurity\Filament\Resources\Traffic\TrafficResource;
use QalamSecurity\Filament\SecurityPage;
use QalamSecurity\Http\Hardening;
use QalamSecurity\Http\LoginGate;
use QalamSecurity\Http\TrafficRecorder;

/**
 * The firewall, IP and country blocking, a hidden sign-in address, live traffic, the malware scan and
 * the plugin and theme file check. Sign-in limits, two-factor rules, the audit log, security headers
 * and the core file check are part of Qalam itself (Security hub).
 */
class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('admin.hubs', function (array $hubs) {
            if (isset($hubs[AdminHubs::SECURITY]['items'])) {
                array_splice($hubs[AdminHubs::SECURITY]['items'], 1, 0, [
                    ['page' => SecurityPage::class],
                    ['page' => TrafficResource::class],
                ]);
            }

            return $hubs;
        });
    }

    public function boot(): void
    {
        $kernel = app(Kernel::class);

        if (method_exists($kernel, 'hasMiddleware') && ! $kernel->hasMiddleware(Hardening::class)) {
            $kernel->pushMiddleware(Hardening::class);
        }

        if (method_exists($kernel, 'hasMiddleware') && ! $kernel->hasMiddleware(LoginGate::class)) {
            EncryptCookies::except([LoginGate::COOKIE]);
            $kernel->pushMiddleware(LoginGate::class);
        }

        if (method_exists($kernel, 'hasMiddleware') && ! $kernel->hasMiddleware(TrafficRecorder::class)) {
            $kernel->pushMiddleware(TrafficRecorder::class);
        }

        Hooks::filter('theme.body_end', fn (string $html) => $html.Traffic::script(), 95);

        Event::listen(Failed::class, fn () => $this->loginTraffic(401));
        Event::listen(Login::class, fn () => $this->loginTraffic(200));
    }

    public function adminPages(): array
    {
        return [SecurityPage::class];
    }

    public function adminResources(): array
    {
        return [TrafficResource::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => Traffic::prune())->daily()->name('qalam-security:prune');

        $schedule->call(function () {
            if (Config::get()['integrity']) {
                Integrity::check();
            }

            if (Config::get()['malware']) {
                Malware::scan();
            }
        })->dailyAt('03:30')->name('qalam-security:integrity')->withoutOverlapping(60);
    }

    private function loginTraffic(int $status): void
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        $request = request();
        $path = null;

        if (! $request->isMethod('GET') && str_starts_with(ltrim($request->path(), '/'), 'livewire')) {
            $referer = (string) $request->headers->get('referer');
            $path = parse_url($referer, PHP_URL_HOST) === $request->getHost() ? (string) (parse_url($referer, PHP_URL_PATH) ?: '/') : null;
        }

        Traffic::record('login', $request, $status, $path);
    }
}
