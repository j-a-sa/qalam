<?php

declare(strict_types=1);

namespace App\Marketplace;

use App\Core\Settings\Settings;
use App\Mail\AdvisoryAlert;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails the site's administrators once about each new high or critical security advisory for an
 * installed plugin/theme. Runs after the daily market check; the admin banner covers the rest.
 */
class AdvisoryAlerts
{
    public const NOTIFIED_KEY = 'market.advisories_notified';

    public const SEVERE = ['high', 'critical'];

    public function __construct(
        private readonly MarketCatalog $catalog,
        private readonly Settings $settings,
    ) {}

    /** @return int how many new advisories were announced */
    public function send(): int
    {
        if (config('qalam.demo.enabled')) {
            return 0;
        }

        $notified = array_map('intval', (array) $this->settings->get(self::NOTIFIED_KEY, []));
        $new = [];

        foreach ($this->catalog->advisoriesInstalled() as $advisory) {
            if (in_array($advisory['severity'], self::SEVERE, true) && $advisory['id'] > 0 && ! in_array($advisory['id'], $notified, true)) {
                $new[] = $advisory;
            }
        }

        if ($new === []) {
            return 0;
        }

        $recipients = User::query()->get()
            ->filter(fn (User $user) => filled($user->email) && ($user->can('plugins.manage') || $user->can('themes.manage')))
            ->pluck('email')
            ->unique()
            ->values()
            ->all();

        foreach ($recipients as $email) {
            try {
                Mail::to($email)->send(new AdvisoryAlert($new));
            } catch (Throwable $e) {
                report($e);
            }
        }

        $ids = array_values(array_unique(array_merge($notified, array_column($new, 'id'))));
        $this->settings->set(self::NOTIFIED_KEY, array_slice($ids, -200));

        return count($new);
    }
}
