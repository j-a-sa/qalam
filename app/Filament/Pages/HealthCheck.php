<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Support\SiteHealth;
use App\Updater\UpdateService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;
use UnitEnum;

/** System → Site health: what needs attention to keep the site safe and working. */
class HealthCheck extends Page
{
    public const TEST_MAIL_LIMIT = 3;

    protected static ?string $slug = 'site-health';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static ?int $navigationSort = 94;

    protected string $view = 'admin.site-health';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('health.title');
    }

    public function getTitle(): string
    {
        return __('health.title');
    }

    public function getSubheading(): ?string
    {
        return __('health.lead');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $count = count(app(SiteHealth::class)->warnings());
        } catch (Throwable) {
            return null;
        }

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('checkUpdates')
                ->label(__('health.check_updates'))
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible(fn () => Updates::canAccess())
                ->action(fn () => $this->checkUpdates()),
            Action::make('testMail')
                ->label(__('health.test_mail'))
                ->icon('heroicon-o-paper-airplane')
                ->visible(fn () => ! config('qalam.demo.enabled') && filled(auth()->user()?->email))
                ->action(fn () => $this->sendTestMail()),
        ];
    }

    public function checkUpdates(): void
    {
        abort_unless(static::canAccess() && Updates::canAccess(), 403);

        $result = app(UpdateService::class)->check();

        match (true) {
            isset($result['version']) => Notification::make()->title(__('updates.available', ['version' => $result['version']]))->success()->send(),
            isset($result['error']) => Notification::make()->title(__('health.check_failed'))->warning()->send(),
            default => Notification::make()->title(__('updates.up_to_date'))->success()->send(),
        };
    }

    public function sendTestMail(): void
    {
        $user = auth()->user();
        abort_unless(static::canAccess() && ! config('qalam.demo.enabled') && filled($user?->email), 403);

        $key = 'qalam-test-mail:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, self::TEST_MAIL_LIMIT)) {
            Notification::make()->title(__('health.test_mail_wait'))->warning()->send();

            return;
        }

        RateLimiter::hit($key, 600);

        try {
            Mail::raw(__('health.test_mail_body'), fn (Message $message) => $message->to($user->email)->subject(__('health.test_mail_subject')));
            app(\App\Core\Settings\Settings::class)->set(\App\Filament\Widgets\FirstSteps::TEST_MAIL_KEY, true);
            Notification::make()->title(__('health.test_mail_sent', ['email' => $user->email]))->success()->send();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title(__('health.test_mail_failed'))->body(__('health.test_mail_failed_help'))->danger()->send();
        }
    }

    public function getViewData(): array
    {
        $checks = app(SiteHealth::class)->checks();

        return [
            'checks' => $checks,
            'problems' => count(array_filter($checks, fn (array $c) => $c['status'] !== SiteHealth::OK)),
            'systemInfo' => MaintenanceTools\SystemInfo::canAccess() ? MaintenanceTools\SystemInfo::getUrl() : null,
        ];
    }
}
