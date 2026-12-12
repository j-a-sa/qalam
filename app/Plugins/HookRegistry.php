<?php

declare(strict_types=1);

namespace App\Plugins;

use Throwable;

class HookRegistry
{
    /**
     * Hooks through which plugins restrict what a visitor may see or do. When a plugin fails inside one,
     * carrying on with the unfiltered value would show what it protects, so the safe value from
     * closedValue() is used instead. The failure is reported but does not count towards switching the
     * plugin off: a visitor could otherwise trigger it on purpose until the protection is gone.
     */
    public const CLOSED = ['post.summary_text', 'frontend.search_query', 'admin.mfa_required', 'page_cache.store'];

    private array $actions = [];

    private array $filters = [];

    private int $sequence = 0;

    private ?string $owner = null;

    private ?string $running = null;

    public function __construct(private readonly ?SafeMode $safeMode = null, private readonly ?HookProfiler $profiler = null) {}

    public function addAction(string $hook, callable $callback, int $priority = 10): void
    {
        $this->actions[$hook][] = $this->entry($callback, $priority);
    }

    public function addFilter(string $hook, callable $callback, int $priority = 10): void
    {
        $this->filters[$hook][] = $this->entry($callback, $priority);
    }

    public function doAction(string $hook, mixed ...$args): void
    {
        $this->profiler?->fired($hook, 'action', count($this->actions[$hook] ?? []));

        foreach ($this->sorted($this->actions[$hook] ?? []) as $entry) {
            $this->call($entry, $args, null, $hook);
        }
    }

    public function applyFilters(string $hook, mixed $value, mixed ...$args): mixed
    {
        $this->profiler?->fired($hook, 'filter', count($this->filters[$hook] ?? []));

        foreach ($this->sorted($this->filters[$hook] ?? []) as $entry) {
            $value = $this->call($entry, [$value, ...$args], $value, $hook);
        }

        return $value;
    }

    /**
     * applyFilters() for a value of a known type: "array", "string", "bool", "int", "float",
     * "null", a class or interface name, or a union such as "string|null". A callback that
     * returns anything else is ignored (the previous value is kept), logged, and its plugin is
     * put into safe mode exactly like one that threw, so one sloppy plugin can't break pages.
     */
    public function applyTypedFilters(string $type, string $hook, mixed $value, mixed ...$args): mixed
    {
        $this->profiler?->fired($hook, 'filter', count($this->filters[$hook] ?? []));

        foreach ($this->sorted($this->filters[$hook] ?? []) as $entry) {
            $result = $this->call($entry, [$value, ...$args], $value, $hook);

            if ($result !== $value && ! self::matchesType($result, $type)) {
                if (in_array($hook, self::CLOSED, true) && $entry['owner'] !== null && $this->safeMode) {
                    report(new \UnexpectedValueException("Filter [{$hook}] of plugin [{$entry['owner']}] returned ".get_debug_type($result).", expected {$type}."));
                    $value = self::closedValue($hook, $value);

                    continue;
                }

                $this->rejectResult($entry, $hook, $type, $result);

                continue;
            }

            $value = $result;
        }

        return $value;
    }

    public static function matchesType(mixed $value, string $type): bool
    {
        foreach (explode('|', $type) as $expected) {
            $expected = ltrim(trim($expected), '\\');
            $matches = match (strtolower($expected)) {
                'mixed' => true,
                'array' => is_array($value),
                'string' => is_string($value),
                'bool' => is_bool($value),
                'int' => is_int($value),
                'float' => is_float($value) || is_int($value),
                'null' => $value === null,
                default => $value instanceof $expected,
            };

            if ($matches) {
                return true;
            }
        }

        return false;
    }

    private function rejectResult(array $entry, string $hook, string $type, mixed $result): void
    {
        $error = new \UnexpectedValueException("Filter [{$hook}] returned ".get_debug_type($result).", expected {$type}.");

        if ($entry['owner'] === null || ! $this->safeMode) {
            report($error);

            return;
        }

        $this->safeMode->fail($entry['owner'], $error);
        $this->removeOwner($entry['owner']);
    }

    public function hasAction(string $hook): bool
    {
        return ! empty($this->actions[$hook]);
    }

    public function hasFilter(string $hook): bool
    {
        return ! empty($this->filters[$hook]);
    }

    public function removeOwner(string $owner): void
    {
        foreach (['actions', 'filters'] as $type) {
            foreach ($this->{$type} as $hook => $entries) {
                $this->{$type}[$hook] = array_values(array_filter($entries, fn (array $e) => $e['owner'] !== $owner));
            }
        }
    }

    public function clear(?string $hook = null): void
    {
        if ($hook === null) {
            $this->actions = [];
            $this->filters = [];

            return;
        }

        unset($this->actions[$hook], $this->filters[$hook]);
    }

    public function withOwner(?string $owner, callable $callback): mixed
    {
        $previous = $this->owner;
        $this->owner = $owner;

        try {
            return $callback();
        } finally {
            $this->owner = $previous;
        }
    }

    public function running(): ?string
    {
        return $this->running;
    }

    public function registered(): array
    {
        return [
            'actions' => array_map('count', array_filter($this->actions)),
            'filters' => array_map('count', array_filter($this->filters)),
        ];
    }

    private function entry(callable $callback, int $priority): array
    {
        return [
            'callback' => $callback,
            'priority' => $priority,
            'order' => $this->sequence++,
            'owner' => $this->owner,
        ];
    }

    private function sorted(array $entries): array
    {
        usort($entries, fn (array $a, array $b) => [$a['priority'], $a['order']] <=> [$b['priority'], $b['order']]);

        return $entries;
    }

    /** What a protecting hook falls back to when a plugin fails in it: hide, find nothing, require, do not store. */
    public static function closedValue(string $hook, mixed $value): mixed
    {
        return match ($hook) {
            'post.summary_text' => '',
            'frontend.search_query' => $value instanceof \Illuminate\Database\Eloquent\Builder ? $value->whereRaw('1 = 0') : $value,
            'admin.mfa_required' => true,
            'page_cache.store' => false,
            default => $value,
        };
    }

    private function call(array $entry, array $args, mixed $fallback, string $hook = ''): mixed
    {
        $previous = $this->running;
        $this->running = $entry['owner'];
        $started = $this->profiler?->enabled() ? hrtime(true) : null;

        try {
            return ($entry['callback'])(...$args);
        } catch (Throwable $e) {
            if ($entry['owner'] === null || ! $this->safeMode) {
                throw $e;
            }

            if (in_array($hook, self::CLOSED, true)) {
                report($e);

                return self::closedValue($hook, $fallback);
            }

            $this->safeMode->strike($entry['owner'], $e);
            $this->removeOwner($entry['owner']);

            return $fallback;
        } finally {
            $this->running = $previous;

            if ($started !== null) {
                $this->profiler->timed($hook, $entry['owner'], (hrtime(true) - $started) / 1e6);
            }
        }
    }
}
