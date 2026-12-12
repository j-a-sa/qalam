<?php

declare(strict_types=1);

namespace App\Core\Audit;

use App\Models\ActivityLog;
use App\Models\User;
use App\Plugins\Hooks;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Writes the audit log: who did what, when, from where (web, api, cli or system), with the values
 * before and after a change. Secrets are masked and long values cut. Recording never throws.
 */
final class Audit
{
    public const SOURCES = ['web', 'api', 'cli', 'system'];

    private const MASK = '••••';

    private const MAX_VALUE = 300;

    private const MAX_FIELDS = 25;

    private const SECRET = '/(password|passwd|secret|token|api_?key|private|recovery|credential|app_authentication)/i';

    private static ?string $source = null;

    private static ?bool $ready = null;

    private static bool $paused = false;

    public static function source(): string
    {
        if (self::$source !== null) {
            return self::$source;
        }

        return app()->runningInConsole() && ! app()->runningUnitTests() ? 'cli' : 'web';
    }

    public static function setSource(?string $source): void
    {
        self::$source = in_array($source, self::SOURCES, true) ? $source : null;
    }

    /** Runs a callback without writing to the log (bulk jobs that record one summary entry themselves). */
    public static function quietly(callable $callback): mixed
    {
        $paused = self::$paused;
        self::$paused = true;

        try {
            return $callback();
        } finally {
            self::$paused = $paused;
        }
    }

    public static function record(string $action, Model|string|null $subject = null, array $properties = [], ?array $changes = null, Authenticatable|int|null $user = null): ?ActivityLog
    {
        if (self::$paused || ! self::ready()) {
            return null;
        }

        try {
            $user ??= self::actor();
            $name = $user instanceof Authenticatable ? trim((string) ($user->name ?? $user->email ?? '')) : '';
            $web = ! in_array(self::source(), ['cli', 'system'], true) && app()->bound('request');
            $request = $web ? request() : null;

            $entry = [
                'user_id' => $user instanceof User ? $user->getKey() : (is_int($user) ? $user : null),
                'user_name' => $name !== '' ? mb_substr($name, 0, 120) : null,
                'source' => self::source(),
                'action' => mb_substr($action, 0, 100),
                'subject' => $subject instanceof Model ? mb_substr(self::label($subject), 0, 255) : ($subject !== null ? mb_substr($subject, 0, 255) : null),
                'subject_type' => $subject instanceof Model ? mb_substr($subject->getMorphClass(), 0, 100) : null,
                'subject_id' => $subject instanceof Model && is_numeric($subject->getKey()) ? (int) $subject->getKey() : null,
                'properties' => $properties === [] ? null : self::clean($properties),
                'changes' => $changes === null || $changes === [] ? null : $changes,
                'ip' => $request?->ip(),
                'user_agent' => $request ? (mb_substr((string) $request->userAgent(), 0, 255) ?: null) : null,
            ];

            $entry = Hooks::applyTypedFilters('array', 'audit.entry', $entry);

            return $entry === [] ? null : ActivityLog::query()->create($entry);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Records a model being created, changed or deleted, with the changed values before and after. */
    public static function model(string $event, Model $model): void
    {
        if ($event === 'updated') {
            $after = array_diff_key($model->getChanges(), array_flip([$model->getUpdatedAtColumn() ?? 'updated_at', 'remember_token', 'last_login_at', 'last_used_at']));

            if ($after === []) {
                return;
            }

            $before = array_intersect_key($model->getRawOriginal(), $after);
            $changes = ['before' => self::values($model, $before), 'after' => self::values($model, $after)];
        } elseif ($event === 'created') {
            $changes = ['after' => self::values($model, $model->getAttributes())];
        } else {
            $changes = ['before' => self::values($model, $model->getRawOriginal() ?: $model->getAttributes())];
        }

        self::record(self::type($model).'.'.$event, $model, changes: $changes);
    }

    /** Records which settings changed (never their values, which can hold keys and passwords). */
    public static function settings(array $keys): void
    {
        if (self::source() !== 'cli' && self::actor() === null) {
            return;
        }

        $keys = array_values(array_filter($keys, fn (string $key) => ! str_starts_with($key, 'security.integrity')));

        if ($keys !== []) {
            self::record('settings.updated', implode(', ', array_slice($keys, 0, 10)), ['keys' => array_slice($keys, 0, 50)]);
        }
    }

    /** Records a console command with its arguments; options that look like secrets are masked. */
    public static function command(string $name, array $arguments, array $options, int $exitCode): void
    {
        $masked = fn (array $values) => array_filter(self::clean(array_filter($values, fn ($value) => $value !== null && $value !== false && $value !== [])), fn ($value) => $value !== null);

        $previous = self::$source;
        self::$source = 'cli';

        try {
            self::record('cli.command', $name, array_filter([
                'arguments' => $masked(array_diff_key($arguments, ['command' => true])),
                'options' => $masked($options),
                'exit_code' => $exitCode,
            ], fn ($value) => $value !== []));
        } finally {
            self::$source = $previous;
        }
    }

    public static function type(Model $model): string
    {
        return mb_strtolower(class_basename($model));
    }

    public static function label(Model $model): string
    {
        $label = $model->getAttribute('title') ?? $model->getAttribute('name') ?? $model->getAttribute('original_name') ?? $model->getAttribute('email') ?? $model->getAttribute('slug');

        if (is_array($label)) {
            $label = $label[app()->getLocale()] ?? reset($label);
        }

        $label = trim(is_scalar($label) ? (string) $label : '');

        return self::type($model).':'.$model->getKey().($label !== '' ? ' '.$label : '');
    }

    public static function masked(string $key): bool
    {
        return (bool) preg_match(self::SECRET, $key);
    }

    /** Masks secrets and cuts long values so an entry stays small and safe to show. */
    public static function clean(array $values, int $depth = 0): array
    {
        $clean = [];

        foreach (array_slice($values, 0, self::MAX_FIELDS, true) as $key => $value) {
            if (is_string($key) && self::masked($key)) {
                $clean[$key] = $value === null || $value === '' ? $value : self::MASK;
            } elseif (is_array($value)) {
                $clean[$key] = $depth < 2 ? self::clean($value, $depth + 1) : '[…]';
            } elseif (is_string($value) && mb_strlen($value) > self::MAX_VALUE) {
                $clean[$key] = mb_substr($value, 0, self::MAX_VALUE).'…';
            } elseif (is_scalar($value) || $value === null) {
                $clean[$key] = $value;
            } else {
                $clean[$key] = '['.get_debug_type($value).']';
            }
        }

        return $clean;
    }

    public static function reset(): void
    {
        self::$ready = null;
        self::$source = null;
        self::$paused = false;
    }

    private static function values(Model $model, array $values): array
    {
        $hidden = array_flip($model->getHidden());
        $values = array_diff_key($values, array_flip(['created_at', 'updated_at']));

        foreach ($values as $key => $value) {
            if (isset($hidden[$key])) {
                $values[$key] = $value === null || $value === '' ? $value : self::MASK;
            } elseif (is_string($value) && in_array($value[0] ?? '', ['{', '['], true) && json_validate($value)) {
                $values[$key] = json_decode($value, true);
            }
        }

        return self::clean($values);
    }

    /** The signed-in user, only when already resolved: looking one up here would cache the wrong person between requests. */
    public static function actor(): ?Authenticatable
    {
        try {
            $guard = auth()->guard();

            return $guard->hasUser() ? $guard->user() : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function ready(): bool
    {
        if (self::$ready === true) {
            return true;
        }

        try {
            return self::$ready = Schema::hasTable('activity_log');
        } catch (Throwable) {
            return false;
        }
    }
}
