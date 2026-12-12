<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Jobs\RunQalamUpdate;
use App\Support\UpdateProgress;
use App\Updater\UpdateHistory;
use App\Updater\UpdateService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Lang;
use UnitEnum;

class Updates extends Page
{
    protected static ?string $slug = 'updates';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?int $navigationSort = 96;

    protected string $view = 'admin.updates';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('updates.title');
    }

    public static function getNavigationBadge(): ?string
    {
        return app(UpdateService::class)->available() || UpdateService::hasPendingUpdate() || UpdateService::pendingMigrations() > 0 ? '1' : null;
    }

    public function getTitle(): string
    {
        return __('updates.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('updates.manage') ?? false;
    }

    public bool $autoSecurity = true;

    public bool $windowEnabled = false;

    public string $windowStart = '02:00';

    public string $windowEnd = '05:00';

    /** @var list<int|string> */
    public array $windowDays = [];

    public function mount(): void
    {
        $this->autoSecurity = app(\App\Updater\AutoSecurityUpdate::class)->enabled();
        $window = app(\App\Updater\UpdateWindow::class)->get();
        $this->windowEnabled = $window['enabled'];
        $this->windowStart = $window['start'];
        $this->windowEnd = $window['end'];
        $this->windowDays = array_map('strval', $window['days']);
    }

    public function saveWindow(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->validate([
            'windowStart' => ['required', 'date_format:H:i'],
            'windowEnd' => ['required', 'date_format:H:i', 'different:windowStart'],
            'windowDays' => [$this->windowEnabled ? 'required' : 'nullable', 'array'],
            'windowDays.*' => ['integer', 'between:0,6'],
        ]);

        app(\App\Updater\UpdateWindow::class)->save($this->windowEnabled, $this->windowStart, $this->windowEnd, array_map('intval', $this->windowDays));
        Notification::make()->title(__('updates.window.saved'))->success()->send();
    }

    /** @return array<int, string> */
    public function weekdays(): array
    {
        $days = [];

        foreach (\App\Updater\UpdateWindow::DAYS as $day) {
            $days[$day] = \Carbon\Carbon::create(2024, 1, 7 + $day)->locale(app()->getLocale())->dayName;
        }

        return $days;
    }

    public function updatedAutoSecurity(bool $value): void
    {
        abort_unless(static::canAccess(), 403);

        app(\App\Core\Settings\Settings::class)->set(\App\Updater\AutoSecurityUpdate::SETTING, $value);
        Notification::make()->title(__($value ? 'updates.auto_security_on' : 'updates.auto_security_off'))->success()->send();
    }

    public function checkNow(UpdateService $updates): void
    {
        abort_unless(static::canAccess(), 403);

        $result = $updates->check();

        if (isset($result['version'])) {
            Notification::make()->title(__('updates.available', ['version' => $result['version']]))->success()->send();
        } elseif (isset($result['error'])) {
            Notification::make()->title($this->errorMessage((string) $result['error']))->warning()->send();
        } else {
            Notification::make()->title(__('updates.up_to_date'))->success()->send();
        }
    }

    /** Starts the update in the background; the overlay on every admin page shows its progress. */
    public function updateNowAction(): Action
    {
        return Action::make('updateNow')
            ->label(__('updates.update_now'))
            ->icon('heroicon-o-arrow-path')
            ->requiresConfirmation()
            ->modalHeading(__('updates.update_now'))
            ->modalDescription(fn () => __('updates.progress.confirm', ['from' => config('qalam.version'), 'to' => self::target()]))
            ->modalSubmitActionLabel(__('updates.update_now'))
            ->disabled(fn () => UpdateProgress::isRunning() || UpdateService::hasPendingUpdate())
            ->action(function (Page $livewire): void {
                abort_unless(static::canAccess(), 403);

                if (UpdateProgress::isRunning() || UpdateService::hasPendingUpdate() || self::target() === '') {
                    Notification::make()->title(__('updates.errors.update_in_progress'))->warning()->send();

                    return;
                }

                UpdateProgress::start((string) config('qalam.version'), self::target());
                RunQalamUpdate::start(auth()->id());
                $livewire->dispatch('qalam-update-started');
            });
    }

    private static function target(): string
    {
        $available = app(UpdateService::class)->available();

        return is_scalar($available['version'] ?? null) ? (string) $available['version'] : '';
    }

    /** Second step of an update, and recovery of one a crashed request left behind. Safe to call again. */
    public function finishUpdate(UpdateService $updates): void
    {
        abort_unless(static::canAccess(), 403);
        @ignore_user_abort(true);
        @set_time_limit(600);

        try {
            $history = $updates->finish();
        } catch (\Throwable $e) {
            Notification::make()->title($this->errorMessage($e->getMessage()))->warning()->send();

            return;
        }

        if ($history) {
            $this->notifyResult($history);
        }

        $this->redirect(static::getUrl(), navigate: false);
    }

    private function notifyResult(UpdateHistory $history): void
    {
        if ($history->status === UpdateHistory::SUCCEEDED) {
            Notification::make()->title(__('updates.done', ['version' => $history->to_version]))->success()->send();

            return;
        }

        // The log ends with the error; earlier lines are the step-by-step log kept in the history.
        $error = trim((string) \Illuminate\Support\Str::afterLast((string) $history->log, "\n"));
        $error = preg_replace('/^rolled_back:\s*/', '', $error);

        Notification::make()
            ->title(__($history->status === UpdateHistory::ROLLED_BACK ? 'updates.rolled_back' : 'updates.failed'))
            ->body(Lang::has('updates.errors.'.explode(':', $error)[0]) ? $this->errorMessage($error) : $error)
            ->danger()
            ->persistent()
            ->send();
    }

    public function migrateNow(): void
    {
        abort_unless(static::canAccess(), 403);

        UpdateService::migrateNow();
        Notification::make()->title(__('updates.migrated'))->success()->send();
        $this->redirect(static::getUrl(), navigate: false);
    }

    public function getViewData(): array
    {
        $available = app(UpdateService::class)->available();
        $target = is_scalar($available['version'] ?? null) ? (string) $available['version'] : '';

        return [
            'current' => config('qalam.version'),
            'available' => $available,
            'compatibility' => $target !== '' ? app(\App\Updater\CompatibilityCheck::class)->against($target) : [],
            'pendingUpdate' => app(UpdateService::class)->pendingUpdate(),
            'pending' => UpdateService::pendingMigrations(),
            'history' => UpdateHistory::query()->with('user')->latest('id')->limit(10)->get(),
            'locale' => app()->getLocale(),
            'preloading' => \App\Core\System\Container::preloading(),
        ];
    }

    private function errorMessage(string $code): string
    {
        $code = explode(':', $code)[0];
        $key = 'updates.errors.'.$code;

        return Lang::has($key) ? __($key) : __('updates.errors.generic', ['code' => $code]);
    }
}
