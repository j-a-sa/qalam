<?php

declare(strict_types=1);

namespace App\Core\Privacy;

use App\Models\ActivityLog;
use App\Models\User;
use App\Plugins\Hooks;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Finds, exports and erases what the site stores about one email address. Core and every plugin
 * describe their records through the "privacy.personal_data" filter, keyed by a unique name:
 *
 *     'label'  => string|Closure     shown in the export and the erase summary
 *     'model'  => class-string<Model>
 *     'email'  => column holding the address (or 'query' => fn (string $email): Builder)
 *     'export' => list of columns to include
 *     'erase'  => 'delete' | 'keep' | array of column => replacement value
 *     'reason' => string|Closure     why kept records stay (legal or accounting duty)
 *
 * Deletes go through the model so its own clean-up (files, children) runs.
 */
class PersonalData
{
    public const DELETE = 'delete';

    public const KEEP = 'keep';

    /** @return array<string, array<string, mixed>> */
    public static function sources(): array
    {
        $core = [
            'account' => [
                'label' => fn () => __('privacy.sources.account'),
                'model' => User::class,
                'email' => 'email',
                'export' => ['name', 'email', 'locale', 'created_at', 'last_login_at'],
                'erase' => self::KEEP,
                'reason' => fn () => __('privacy.sources.account_kept'),
            ],
            'activity' => [
                'label' => fn () => __('privacy.sources.activity'),
                'model' => ActivityLog::class,
                'query' => fn (string $email) => ActivityLog::query()->whereIn('user_id', User::query()->whereRaw('lower(email) = ?', [$email])->select('id')),
                'export' => ['action', 'subject', 'ip', 'user_agent', 'created_at'],
                'erase' => ['ip' => null, 'user_agent' => null],
            ],
        ];

        $sources = [];

        foreach (Hooks::applyTypedFilters('array', 'privacy.personal_data', $core) as $key => $source) {
            if (is_string($key) && is_array($source) && is_string($source['model'] ?? null) && is_subclass_of($source['model'], Model::class) && (($source['query'] ?? null) instanceof Closure || preg_match('/^[a-z_][a-z0-9_]*$/', (string) ($source['email'] ?? '')) === 1)) {
                $sources[$key] = $source;
            }
        }

        return $sources;
    }

    public static function normalize(string $email): ?string
    {
        $email = mb_strtolower(trim($email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** @return array{email: string, generated_at: string, site: string, groups: array<string, array{label: string, items: list<array<string, mixed>>}>} */
    public static function export(string $email): array
    {
        $email = self::normalize($email) ?? throw new \InvalidArgumentException(__('privacy.invalid_email'));
        $groups = [];

        foreach (self::sources() as $key => $source) {
            $items = self::query($source, $email)->get()->map(fn (Model $row) => self::row($row, (array) ($source['export'] ?? [])))->all();

            if ($items !== []) {
                $groups[$key] = ['label' => self::text($source['label'] ?? $key), 'items' => $items];
            }
        }

        return ['email' => $email, 'generated_at' => now()->toIso8601String(), 'site' => (string) config('app.url'), 'groups' => $groups];
    }

    /** @return array<string, array{label: string, erased: int, kept: int, reason: ?string}> */
    public static function erase(string $email): array
    {
        $email = self::normalize($email) ?? throw new \InvalidArgumentException(__('privacy.invalid_email'));
        $summary = [];

        foreach (self::sources() as $key => $source) {
            $mode = $source['erase'] ?? self::KEEP;
            $query = self::query($source, $email);
            $count = (clone $query)->count();

            if ($count === 0) {
                continue;
            }

            $erased = 0;

            if ($mode === self::DELETE) {
                DB::transaction(function () use ($query, &$erased) {
                    $query->get()->each(function (Model $row) use (&$erased) {
                        $erased += $row->delete() ? 1 : 0;
                    });
                });
            } elseif (is_array($mode) && $mode !== []) {
                $erased = $query->update($mode);
            }

            $summary[$key] = [
                'label' => self::text($source['label'] ?? $key),
                'erased' => $erased,
                'kept' => $count - $erased,
                'reason' => $count > $erased && isset($source['reason']) ? self::text($source['reason']) : null,
            ];
        }

        return $summary;
    }

    private static function query(array $source, string $email): Builder
    {
        if (($source['query'] ?? null) instanceof Closure) {
            return ($source['query'])($email);
        }

        return $source['model']::query()->whereRaw('lower('.$source['email'].') = ?', [$email]);
    }

    /** @return array<string, mixed> */
    private static function row(Model $row, array $columns): array
    {
        $out = [];

        foreach ($columns as $column) {
            try {
                $value = $row->getAttribute($column);
            } catch (Throwable) {
                continue;
            }

            $out[$column] = $value instanceof DateTimeInterface ? $value->format(DATE_ATOM) : $value;
        }

        return $out;
    }

    private static function text(mixed $value): string
    {
        return (string) ($value instanceof Closure ? $value() : $value);
    }
}
