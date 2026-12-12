<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Updater\SmokeTest;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Runs the update health check (SmokeTest) after upgraded plugins were re-activated, and puts the previous
 * version of each back (PreviousVersions) when the site answers with server errors. Only upgrades are
 * checked: a manual rollback to an older version is left alone, and a plugin rolled back by this check
 * is not checked again for an hour, so two broken versions never take turns.
 */
class UpgradeHealth
{
    public const GUARD_SECONDS = 3600;

    public function __construct(
        private readonly PreviousVersions $previous,
        private readonly SmokeTest $smoke,
    ) {}

    /**
     * @param  list<string>  $slugs  plugins upgraded and re-activated in this request
     * @return array<string, string> slug => the version it was rolled back to
     */
    public function check(array $slugs): array
    {
        $manager = app(PluginManager::class);
        $candidates = [];

        foreach ($slugs as $slug) {
            $current = $manager->manifest($slug)?->version();
            $previous = $this->previous->version('plugin', $slug);

            if ($current !== null && $previous !== null && version_compare($current, $previous, '>') && ! Cache::has(self::guard($slug))) {
                $candidates[$slug] = $current;
            }
        }

        if ($candidates === []) {
            return [];
        }

        $result = $this->smoke->run();

        if ($result['skipped'] || $result['failures'] === []) {
            return [];
        }

        $rolledBack = [];

        foreach ($candidates as $slug => $version) {
            try {
                $to = $this->previous->restore('plugin', $slug);
                Cache::put(self::guard($slug), true, self::GUARD_SECONDS);
                $rolledBack[$slug] = $to;
                $message = __('plugins.health_rolled_back', ['from' => $version, 'to' => $to, 'errors' => implode('; ', $result['failures'])]);

                PluginRecord::query()->where('slug', $slug)->update(['last_error' => mb_substr($message, 0, 1000), 'failed_at' => now()]);
                report(new RuntimeException("Plugin [{$slug}] {$version} failed the health check and was rolled back to {$to}: ".implode('; ', $result['failures'])));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $rolledBack;
    }

    private static function guard(string $slug): string
    {
        return 'qalam.plugin_health_rolled_back.'.$slug;
    }
}
