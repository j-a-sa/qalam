<?php

declare(strict_types=1);

namespace App\Updater;

use App\Core\Settings\Settings;
use App\Mail\UpdateAvailable;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells administrators about a newer Qalam release: a banner across the admin that each user can hide
 * for that version (security releases cannot be hidden), and one email per new version.
 */
class UpdateNotice
{
    public const DISMISSED_KEY = 'updates.dismissed';

    public const NOTIFIED_KEY = 'updates.notified';

    public function __construct(
        private readonly UpdateService $updates,
        private readonly Settings $settings,
    ) {}

    /** The release the banner shows to this user, or null. */
    public function banner(?User $user): ?array
    {
        if (! $user?->can('updates.manage') || UpdateService::hasPendingUpdate()) {
            return null;
        }

        $available = $this->updates->available();

        if ($available === null) {
            return null;
        }

        $security = ($available['security'] ?? false) === true;

        if (! $security && $this->dismissedVersion($user) === (string) $available['version']) {
            return null;
        }

        return ['version' => (string) $available['version'], 'security' => $security];
    }

    public function dismiss(User $user): void
    {
        $available = $this->updates->available();

        if ($available === null || ($available['security'] ?? false) === true) {
            return;
        }

        $dismissed = array_filter((array) $this->settings->get(self::DISMISSED_KEY, []), 'is_string');
        $dismissed[(string) $user->getKey()] = (string) $available['version'];
        $this->settings->set(self::DISMISSED_KEY, $dismissed);
    }

    /** @return bool whether an email went out */
    public function sendEmail(): bool
    {
        if (config('qalam.demo.enabled')) {
            return false;
        }

        $available = $this->updates->available();

        if ($available === null || (string) $this->settings->get(self::NOTIFIED_KEY, '') === (string) $available['version']) {
            return false;
        }

        $recipients = User::query()->get()
            ->filter(fn (User $user) => filled($user->email) && $user->can('updates.manage'))
            ->pluck('email')
            ->unique()
            ->values()
            ->all();

        $sent = 0;

        foreach ($recipients as $email) {
            try {
                Mail::to($email)->send(new UpdateAvailable($available));
                $sent++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        if ($sent > 0 || $recipients === []) {
            $this->settings->set(self::NOTIFIED_KEY, (string) $available['version']);
        }

        return $sent > 0;
    }

    private function dismissedVersion(User $user): ?string
    {
        $dismissed = (array) $this->settings->get(self::DISMISSED_KEY, []);
        $value = $dismissed[(string) $user->getKey()] ?? null;

        return is_string($value) ? $value : null;
    }
}
