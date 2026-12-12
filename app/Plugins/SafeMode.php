<?php

declare(strict_types=1);

namespace App\Plugins;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Throwable;

class SafeMode
{
    private static ?string $current = null;

    private static bool $handlerRegistered = false;

    public function failuresPath(): string
    {
        // Parallel test processes share storage/; give each its own file so they can't race on it.
        $token = app()->runningUnitTests() ? getenv('TEST_TOKEN') : false;

        return storage_path('app/qalam/plugin-failures'.($token !== false && $token !== '' ? '-'.$token : '').'.json');
    }

    public function enabled(): bool
    {
        return filter_var(config('qalam.safe_mode'), FILTER_VALIDATE_BOOLEAN);
    }

    public function registerShutdownHandler(): void
    {
        if (self::$handlerRegistered) {
            return;
        }

        self::$handlerRegistered = true;
        $path = $this->failuresPath();

        register_shutdown_function(function () use ($path) {
            $error = error_get_last();
            $slug = self::$current;

            if (! $slug) {
                try {
                    $slug = app()->resolved(HookRegistry::class) ? app(HookRegistry::class)->running() : null;
                } catch (Throwable) {
                    $slug = null;
                }
            }

            if (! $error || ! $slug || ! in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR], true)) {
                return;
            }

            // Running out of memory or time is a property of the whole request (a big page, a slow
            // host), not proof that the plugin whose hook happened to be running is broken. Switching
            // it off for that would let anyone who can make a request slow turn off access controls
            // such as the members-only gate or the MFA requirement.
            if (self::isCoreFault((string) $error['message'])) {
                \App\Updater\Updater::resetOpcache();

                return;
            }

            if (self::isResourceLimit((string) $error['message'])) {
                return;
            }

            self::record($path, $slug, PluginError::describeFatal($error, $slug));
        });
    }

    public function run(string $slug, callable $callback): bool
    {
        $previous = self::$current;
        self::$current = $slug;

        try {
            $callback();

            return true;
        } catch (Throwable $e) {
            $this->fail($slug, $e);

            return false;
        } finally {
            self::$current = $previous;
        }
    }

    public function fail(string $slug, Throwable|string $error): void
    {
        report($error instanceof Throwable ? $error : new \RuntimeException($error));

        $message = $error instanceof Throwable ? PluginError::describe($error, $slug) : $error;

        if (self::isCoreFault($message)) {
            \App\Updater\Updater::resetOpcache();

            return;
        }

        self::record($this->failuresPath(), $slug, $message);
    }

    public function strike(string $slug, Throwable $error): void
    {
        $threshold = max(1, (int) config('qalam.hook_failure_threshold', 5));
        $key = 'qalam.hook-strikes.'.$slug;

        try {
            Cache::add($key, 0, 3600);
            $strikes = (int) Cache::increment($key);
        } catch (Throwable) {
            $strikes = $threshold;
        }

        if ($strikes < $threshold) {
            report($error);

            return;
        }

        // A hook that keeps throwing marks the plugin degraded for the admin, but never switches it off:
        // a visitor's bad request (or a database blip) must not turn off a site's forms, security or SEO.
        Cache::forget($key);
        report($error);
        self::record($this->hookErrorsPath(), $slug, PluginError::describe($error, $slug));
    }

    public function hookErrorsPath(): string
    {
        return str_replace('plugin-failures', 'plugin-hook-errors', $this->failuresPath());
    }

    /** @return array<string, array{message: string, at: string}> plugins whose hooks kept throwing, still active */
    public function hookErrors(): array
    {
        $raw = @file_get_contents($this->hookErrorsPath());
        $data = $raw === false ? null : json_decode($raw, true);

        return is_array($data) ? $data : [];
    }

    public function clearHookErrors(): void
    {
        @unlink($this->hookErrorsPath());
    }

    public function pending(): array
    {
        // The file can disappear between a check and the read (cleared by another request), so just read.
        $raw = @file_get_contents($this->failuresPath());
        $data = $raw === false ? null : json_decode($raw, true);

        return is_array($data) ? $data : [];
    }

    public function clear(): void
    {
        File::delete($this->failuresPath());
    }

    /** PHP's fatal errors for the memory_limit and max_execution_time limits. */
    public static function isResourceLimit(string $message): bool
    {
        return str_starts_with($message, 'Allowed memory size of')
            || str_starts_with($message, 'Out of memory')
            || str_starts_with($message, 'Maximum execution time of');
    }

    /**
     * A core class that cannot be loaded means core's own files are incomplete or mixed (a request that ran
     * while an update swapped the files, or opcache still serving the old class map), not that the plugin
     * whose code happened to be running is broken. Switching plugins off for it would disable every plugin.
     */
    public static function isCoreFault(string $message): bool
    {
        return preg_match('/^(Class|Interface|Trait|Enum) "App\\\\[^"]+" not found/', $message) === 1;
    }

    private static function record(string $path, string $slug, string $message): void
    {
        if (! is_dir(dirname($path))) {
            @mkdir(dirname($path), 0755, true);
        }

        $lock = @fopen($path.'.lock', 'c');

        if ($lock !== false) {
            @flock($lock, LOCK_EX);
        }

        try {
            $data = is_file($path) ? (json_decode((string) @file_get_contents($path), true) ?: []) : [];
            $data[$slug] = ['message' => mb_substr($message, 0, 1000), 'at' => gmdate('c')];
            $tmp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';

            if (@file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false || ! @rename($tmp, $path)) {
                @unlink($tmp);
            }
        } finally {
            if ($lock !== false) {
                @flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }
}
