<?php

declare(strict_types=1);

namespace App\Core\Settings;

use App\Core\Cache\ObjectCache;
use App\Core\Cache\PageCache;
use App\Installer\Installer;
use App\Models\Setting;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Settings implements \App\Contracts\SettingsStore
{
    private const CACHE_KEY = 'qalam.settings';

    /**
     * Keys only the admin reads (update checks, notices, onboarding, market bookkeeping). Saving them
     * does not empty the page cache, so visitors keep getting cached pages.
     */
    private const QUIET = [
        'updates.available', 'updates.checked_at', 'updates.dismissed', 'updates.notified', 'updates.auto_security',
        'onboarding.dismissed', 'onboarding.test_mail_sent', 'market.advisories_notified', 'maintenance.bypass_token',
        'site.install_id', 'market.site_token', 'market.connection', 'market.pending_connection',
        'search.reindex', 'search.built', 'backups.status',
    ];

    private ?array $loaded = null;

    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->all(), $key, $default);
    }

    public function set(string $key, mixed $value): void
    {
        [$group, $name] = $this->split($key);

        Setting::query()->updateOrCreate(['group' => $group, 'key' => $name], ['value' => $value]);

        $this->changed([$key]);
    }

    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            [$group, $name] = $this->split($key);
            Setting::query()->updateOrCreate(['group' => $group, 'key' => $name], ['value' => $value]);
        }

        $this->changed(array_keys($values));
    }

    public function group(string $group): array
    {
        return $this->all()[$group] ?? [];
    }

    public function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        if (! Installer::isInstalled()) {
            return $this->loaded = [];
        }

        try {
            return $this->loaded = retry(2, fn () => $this->load(), 100);
        } catch (Throwable $e) {
            report($e);

            if (app()->bound('request')) {
                request()->attributes->set('qalam.no_cache', true);
            }

            return $this->loaded = [];
        }
    }

    /**
     * When the database cannot be read even after a retry, this request runs on defaults; the failure
     * is reported and the page is kept out of the page cache so the defaults are not served for an hour.
     */
    private function load(): array
    {
        return app(ObjectCache::class)->remember('settings', self::CACHE_KEY, 86400, function () {
            if (! Schema::hasTable('settings')) {
                return [];
            }

            $result = [];

            foreach (Setting::query()->get(['group', 'key', 'value']) as $row) {
                $result[$row->group][$row->key] = $row->value;
            }

            return $result;
        });
    }

    public function flush(): void
    {
        $this->forgetCached();
        app(PageCache::class)->flush();
    }

    private function changed(array $keys): void
    {
        if (($loud = array_values(array_diff(array_map('strval', $keys), self::QUIET))) !== []) {
            $this->flush();
            \App\Core\Audit\Audit::settings($loud);

            return;
        }

        $this->forgetCached();
    }

    private function forgetCached(): void
    {
        $this->loaded = null;
        app(ObjectCache::class)->forget('settings');
    }

    private function split(string $key): array
    {
        $parts = explode('.', $key, 2);

        return count($parts) === 2 ? $parts : ['general', $parts[0]];
    }
}
