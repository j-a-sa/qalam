<?php

declare(strict_types=1);

namespace App\Core\Cache;

use App\Core\System\ServerCapabilities;
use App\Plugins\Hooks;
use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Keeps built data (settings, menus, term lists, theme fragments, generated documents) between
 * requests, in Redis, APCu or files, whichever the server offers (see driver()).
 *
 * Entries live in groups. Each group has a version kept in a small file, so a change made from the
 * command line reaches the web server's APCu too: changing the version retires the whole group.
 * Groups in LINKED also carry the page-cache generation, so everything that empties the page cache
 * (content, menus, settings, plugins, themes) retires them with it.
 */
class ObjectCache
{
    public const STORE = 'qalam-objects';

    public const GROUPS = ['settings', 'menus', 'terms', 'fragments', 'documents'];

    public const LINKED = ['menus', 'terms', 'fragments', 'documents'];

    public const DRIVERS = ['auto', 'redis', 'apcu', 'file'];

    private ?array $versions = null;

    private bool $failed = false;

    /** The configured driver when the server supports it, otherwise the best available one. */
    public static function driver(): string
    {
        $chosen = strtolower((string) config('qalam.object_cache.driver', 'auto'));
        $available = [
            'redis' => ServerCapabilities::redisAvailable(),
            'apcu' => ServerCapabilities::apcuAvailable(),
            'file' => true,
        ];

        if (($available[$chosen] ?? false) === true) {
            return $chosen;
        }

        foreach (['redis', 'apcu'] as $driver) {
            if ($available[$driver]) {
                return $driver;
            }
        }

        return 'file';
    }

    /** @return array<string, mixed> */
    public static function storeConfig(): array
    {
        if (config('cache.default') === 'array') {
            return ['driver' => 'array', 'serialize' => true];
        }

        return match (self::driver()) {
            'redis' => ['driver' => 'redis', 'connection' => 'cache', 'lock_connection' => 'default', 'prefix' => 'qalam_objects'],
            'apcu' => ['driver' => 'apc', 'prefix' => 'qalam_objects:'],
            default => ['driver' => 'file', 'path' => storage_path('framework/cache/objects'), 'lock_path' => storage_path('framework/cache/objects')],
        };
    }

    /**
     * The cached value for a key in a group, built and kept for $seconds when missing. When the store
     * cannot be reached, the value is built every time instead of failing the page.
     */
    public function remember(string $group, mixed $key, int $seconds, Closure $build): mixed
    {
        if ($this->failed) {
            return $build();
        }

        $name = $this->key($group, $key);

        try {
            $value = $this->store()->get($name);
        } catch (Throwable $e) {
            return $this->fail($e, $build);
        }

        if (is_array($value) && array_key_exists('v', $value)) {
            return $value['v'];
        }

        $value = $build();

        try {
            $this->store()->put($name, ['v' => $value], max(1, $seconds));
        } catch (Throwable $e) {
            $this->fail($e);
        }

        return $value;
    }

    /** Retires every entry of a group. */
    public function forget(string $group): void
    {
        $this->bump([$group]);
        Hooks::doAction('cache.objects.forgotten', $group);
    }

    /** Retires every group and empties the store when it holds nothing else. */
    public function flush(): void
    {
        $this->bump(self::GROUPS);

        try {
            if (self::storeConfig()['driver'] !== 'redis') {
                $this->store()->clear();
            }
        } catch (Throwable $e) {
            report($e);
        }

        Hooks::doAction('cache.objects.flushed');
    }

    public function version(string $group): string
    {
        $this->versions ??= $this->readVersions();

        return (string) ($this->versions[$group] ?? '0');
    }

    /** Whether the store answers, for the system status page and qalam:doctor. */
    public function healthy(): bool
    {
        try {
            $this->store()->put('qalam.objects.ping', ['v' => 1], 10);

            return ($this->store()->get('qalam.objects.ping')['v'] ?? null) === 1;
        } catch (Throwable) {
            return false;
        }
    }

    public function store(): Repository
    {
        return Cache::store(self::STORE);
    }

    /** Forgets what this request read, so the next call sees changes made meanwhile (the scheduler, tests). */
    public function refresh(): void
    {
        $this->versions = null;
        $this->failed = false;
    }

    private function key(string $group, mixed $key): string
    {
        $parts = [$group, $this->version($group)];

        if (in_array($group, self::LINKED, true)) {
            $parts[] = app(PageCache::class)->generation();
        }

        return 'qalam.'.$group.'.'.sha1(implode('|', $parts).'|'.serialize($key));
    }

    private function bump(array $groups): void
    {
        $path = self::versionsPath();
        $handle = false;

        try {
            if (! is_dir(dirname($path))) {
                @mkdir(dirname($path), 0755, true);
            }

            $handle = @fopen($path, 'c+');

            if ($handle !== false) {
                flock($handle, LOCK_EX);
            }

            $versions = $handle !== false ? json_decode((string) stream_get_contents($handle), true) : $this->readVersions();
            $versions = is_array($versions) ? $versions : [];

            foreach ($groups as $group) {
                $versions[$group] = bin2hex(random_bytes(6));
            }

            $this->versions = $versions;

            if ($handle !== false) {
                ftruncate($handle, 0);
                rewind($handle);
                fwrite($handle, (string) json_encode($versions));
                fflush($handle);
            } else {
                @file_put_contents($path, json_encode($versions), LOCK_EX);
            }
        } catch (Throwable $e) {
            report($e);
        } finally {
            if ($handle !== false) {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        }
    }

    private function readVersions(): array
    {
        $versions = json_decode((string) @file_get_contents(self::versionsPath()), true);

        return is_array($versions) ? $versions : [];
    }

    private static function versionsPath(): string
    {
        return PageCacheServer::directory(base_path()).'.objects.json';
    }

    private function fail(Throwable $e, ?Closure $build = null): mixed
    {
        report($e);
        $this->failed = true;

        return $build?->__invoke();
    }
}
