<?php

declare(strict_types=1);

namespace App\Updater;

use App\Core\Settings\Settings;
use App\Support\UpdateProgress;
use Throwable;

/**
 * Installs a security release by itself after the daily update check, unless the site turned this off.
 * It stages the files (UpdateService::run()); the scheduler's finish-update job completes the update in a
 * new process a minute later. Releases with an incompatible plugin or theme are left to an administrator, and
 * so is a release whose update already failed or was rolled back. With an update window (UpdateWindow) it
 * waits for the window; the scheduler tries again every hour.
 */
class AutoSecurityUpdate
{
    public const SETTING = 'updates.auto_security';

    public function __construct(
        private readonly UpdateService $updates,
        private readonly Settings $settings,
        private readonly CompatibilityCheck $compatibility,
        private ?UpdateWindow $window = null,
    ) {
        $this->window ??= app(UpdateWindow::class);
    }

    public function enabled(): bool
    {
        return (bool) $this->settings->get(self::SETTING, true);
    }

    /** @return string what happened: off, none, not_security, blocked, failed_before, outside_window, busy, staged, failed */
    public function run(): string
    {
        if (! $this->enabled() || config('qalam.demo.enabled')) {
            return 'off';
        }

        $available = $this->updates->available();

        if ($available === null) {
            return 'none';
        }

        if (($available['security'] ?? false) !== true) {
            return 'not_security';
        }

        if ($this->compatibility->against((string) $available['version']) !== []) {
            return 'blocked';
        }

        if (UpdateHistory::query()->where('to_version', (string) $available['version'])->whereIn('status', [UpdateHistory::FAILED, UpdateHistory::ROLLED_BACK])->exists()) {
            return 'failed_before';
        }

        if (! $this->window->allows()) {
            return 'outside_window';
        }

        if (UpdateProgress::isRunning() || UpdateService::hasPendingUpdate()) {
            return 'busy';
        }

        try {
            UpdateProgress::start((string) config('qalam.version'), (string) $available['version']);
            $history = $this->updates->run();
        } catch (Throwable $e) {
            if ($e->getMessage() === 'update_in_progress') {
                return 'busy';
            }

            report($e);
            UpdateProgress::fail(UpdateProgress::friendly($e->getMessage()));

            return 'failed';
        }

        return $history->status === UpdateHistory::STARTED ? 'staged' : 'failed';
    }
}
