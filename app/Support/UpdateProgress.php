<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Lang;

/**
 * Progress of a core update for the blocking overlay. Kept in a plain file under storage/app so that
 * optimize:clear, cache flushes and maintenance mode leave it alone. Writes are atomic (temp + rename).
 */
final class UpdateProgress
{
    public const STEPS = ['maintenance', 'download', 'verify', 'backup', 'extract', 'migrate', 'health', 'cache', 'finish'];

    public const STALE_MINUTES = 30;

    public const IDLE = 'idle';

    public const RUNNING = 'running';

    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    public static function path(): string
    {
        return (string) (config('qalam.update_progress_file') ?: storage_path('app/qalam-update.json'));
    }

    /** @return array<string, string> step key => label, in order */
    public static function steps(): array
    {
        $steps = [];

        foreach (self::STEPS as $key) {
            $steps[$key] = __('updates.steps.'.$key);
        }

        return $steps;
    }

    public static function start(string $from, string $to): array
    {
        if (self::isRunning()) {
            return self::get();
        }

        $state = [
            'status' => self::RUNNING,
            'from' => $from,
            'to' => $to,
            'step' => null,
            'index' => -1,
            'percent' => 0,
            'stage' => 'queued',
            'started_at' => now()->getTimestamp(),
            'updated_at' => now()->getTimestamp(),
            'finished_at' => null,
            'error' => null,
        ];

        self::write($state);

        return $state;
    }

    public static function step(string $key): void
    {
        $state = self::get();
        $index = array_search($key, self::STEPS, true);

        if ($state['status'] !== self::RUNNING || $index === false || $index < $state['index']) {
            return;
        }

        $state['step'] = $key;
        $state['index'] = $index;
        $state['percent'] = (int) round($index / count(self::STEPS) * 100);
        $state['stage'] = 'working';
        $state['updated_at'] = now()->getTimestamp();
        self::write($state);
    }

    /** The files are in place; the migrations must run in a new request that loads the new code. */
    public static function staged(): void
    {
        $state = self::get();

        if ($state['status'] !== self::RUNNING) {
            return;
        }

        $state['stage'] = 'staged';
        $state['updated_at'] = now()->getTimestamp();
        self::write($state);
    }

    public static function complete(): void
    {
        $state = self::get();

        if ($state['status'] !== self::RUNNING) {
            return;
        }

        $state['status'] = self::SUCCESS;
        $state['step'] = 'finish';
        $state['index'] = count(self::STEPS) - 1;
        $state['percent'] = 100;
        $state['stage'] = 'done';
        $state['finished_at'] = now()->getTimestamp();
        $state['updated_at'] = now()->getTimestamp();
        self::write($state);
    }

    public static function fail(string $message): void
    {
        $state = self::get();

        if ($state['status'] !== self::RUNNING) {
            return;
        }

        $state['status'] = self::FAILED;
        $state['stage'] = 'done';
        $state['error'] = $message;
        $state['finished_at'] = now()->getTimestamp();
        $state['updated_at'] = now()->getTimestamp();
        self::write($state);
    }

    public static function get(): array
    {
        $raw = @file_get_contents(self::path());
        $state = is_string($raw) ? json_decode($raw, true) : null;
        $default = ['status' => self::IDLE, 'from' => null, 'to' => null, 'step' => null, 'index' => -1, 'percent' => 0, 'stage' => null, 'started_at' => null, 'updated_at' => null, 'finished_at' => null, 'error' => null];

        if (! is_array($state) || ! in_array($state['status'] ?? null, [self::RUNNING, self::SUCCESS, self::FAILED], true)) {
            return $default;
        }

        return array_replace($default, array_intersect_key($state, $default));
    }

    public static function isRunning(): bool
    {
        $state = self::get();

        return $state['status'] === self::RUNNING && (int) $state['started_at'] > now()->getTimestamp() - self::STALE_MINUTES * 60;
    }

    public static function clear(): void
    {
        @unlink(self::path());
    }

    /** A message for the browser: never the raw exception text, which stays in the log. */
    public static function friendly(string $error): string
    {
        $rolledBack = str_starts_with($error, 'rolled_back');
        $code = trim(explode(':', (string) preg_replace('/^rolled_back:\s*/', '', $error))[0]);
        $message = $code !== '' && preg_match('/^[a-z_]+$/', $code) && Lang::has('updates.errors.'.$code) ? __('updates.errors.'.$code) : __('updates.progress.failed');

        return $rolledBack ? __('updates.progress.rolled_back', ['reason' => $message]) : $message;
    }

    private static function write(array $state): void
    {
        $path = self::path();
        $dir = dirname($path);

        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $tmp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';

        if (@file_put_contents($tmp, json_encode($state, JSON_UNESCAPED_UNICODE)) === false || ! @rename($tmp, $path)) {
            @unlink($tmp);
        }
    }
}
