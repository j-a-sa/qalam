<?php

namespace QalamSeo\Models;

use App\Core\Cache\PageCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Redirect extends Model
{
    public const CACHE = 'qalam-seo.redirects';

    protected $table = 'qalam_seo_redirects';

    protected $fillable = ['from_path', 'to_url', 'status', 'hits', 'last_hit_at', 'is_active', 'is_regex'];

    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'hits' => 'integer',
            'last_hit_at' => 'datetime',
            'is_active' => 'boolean',
            'is_regex' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Redirect $redirect) {
            if ($redirect->is_regex) {
                $redirect->from_path = trim((string) $redirect->from_path);

                if (! self::validPattern($redirect->from_path)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['from_path' => __('qalam-seo::messages.bad_regex')]);
                }

                return;
            }

            $redirect->from_path = self::normalize((string) $redirect->from_path);

            if ((int) $redirect->status !== 410 && self::loops($redirect->from_path, (string) $redirect->to_url)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['to_url' => __('qalam-seo::messages.loop')]);
            }
        });

        $forget = function () {
            Cache::forget(self::CACHE);
            app(PageCache::class)->flush();
        };

        static::saved($forget);
        static::deleted($forget);
    }

    public static function normalize(string $path): string
    {
        $path = (string) parse_url(trim($path), PHP_URL_PATH);
        $path = '/'.trim(rawurldecode($path), '/');

        return mb_strtolower($path);
    }

    /**
     * Whether redirecting $from to $to would send visitors back to a path the same rule
     * matches again: /a -> /a, or /old/* -> /old/new/* (or any target under /old/).
     * Targets on other hosts never loop.
     */
    public static function loops(string $from, string $to): bool
    {
        $to = trim($to);

        if ($to === '') {
            return false;
        }

        if (preg_match('~^[a-z][a-z0-9+.-]*:|^//~i', $to)) {
            $host = mb_strtolower((string) parse_url($to, PHP_URL_HOST));
            $own = array_filter([mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)), request() ? mb_strtolower(request()->getHost()) : null]);

            if ($host === '' || ! in_array($host, $own, true)) {
                return false;
            }
        }

        $from = self::normalize($from);
        $target = self::normalize(str_replace('*', '', $to));

        if (! str_ends_with($from, '/*')) {
            return ! str_contains($to, '*') && $target === $from;
        }

        $base = substr($from, 0, -2);

        // Everything under the wildcard base (and the base itself when the rest is empty) matches the rule again.
        return $target === ($base === '' ? '/' : $base) || str_starts_with($target.'/', $base.'/');
    }

    public static function table(): array
    {
        return Cache::remember(self::CACHE, now()->addMinutes(10), fn () => static::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'from_path', 'to_url', 'status', 'is_regex'])
            ->map(fn (Redirect $r) => ['id' => $r->id, 'from' => $r->from_path, 'to' => (string) $r->to_url, 'status' => $r->status, 'regex' => (bool) $r->is_regex])
            ->all());
    }

    public static function match(string $path): ?array
    {
        $path = self::normalize($path);

        $rules = self::table();

        foreach ($rules as $rule) {
            if (empty($rule['regex']) && $rule['from'] === $path) {
                return $rule;
            }
        }

        foreach ($rules as $rule) {
            if (empty($rule['regex']) && str_ends_with($rule['from'], '/*') && str_starts_with($path.'/', substr($rule['from'], 0, -1))) {
                $rest = ltrim(substr($path, strlen(substr($rule['from'], 0, -2))), '/');

                return ['to' => str_replace('*', $rest, $rule['to'])] + $rule;
            }
        }

        foreach ($rules as $rule) {
            if (empty($rule['regex']) || @preg_match(self::pattern($rule['from']), $path, $groups) !== 1) {
                continue;
            }

            $to = (string) preg_replace_callback('/\$(\d)/', fn (array $m) => (string) ($groups[(int) $m[1]] ?? ''), $rule['to']);
            $relative = ! preg_match('~^[a-z][a-z0-9+.-]*:|^//~i', $rule['to']);

            // A captured part may not turn an internal target into another host, and a rule never sends a path to itself.
            if ($relative && (preg_match('~^(//|/\\\\)~', $to) || ((int) $rule['status'] !== 410 && self::normalize($to) === $path))) {
                continue;
            }

            return ['to' => $to] + $rule;
        }

        return null;
    }

    /** Regex rules match the lowercased path, case-insensitively, as written (anchor with ^ and $). */
    public static function pattern(string $regex): string
    {
        return '~'.str_replace('~', '\\~', $regex).'~iu';
    }

    public static function validPattern(string $regex): bool
    {
        return $regex !== '' && mb_strlen($regex) <= 500 && @preg_match(self::pattern($regex), '') !== false;
    }
}
