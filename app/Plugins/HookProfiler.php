<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Core\Settings\Settings;
use Throwable;

final class HookProfiler
{
    public const SETTING = 'developer.hook_debug';

    private bool $enabled = false;

    private array $hooks = [];

    public static function wanted(): bool
    {
        if (filter_var(config('qalam.hook_debug'), FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        try {
            return (bool) app(Settings::class)->get(self::SETTING, false);
        } catch (Throwable) {
            return false;
        }
    }

    public function enable(): void
    {
        $this->enabled = true;
    }

    public function disable(): void
    {
        $this->enabled = false;
        $this->hooks = [];
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function fired(string $hook, string $type, int $listeners): void
    {
        if (! $this->enabled) {
            return;
        }

        $this->hooks[$hook] ??= ['hook' => $hook, 'type' => $type, 'calls' => 0, 'listeners' => 0, 'ms' => 0.0, 'owners' => []];
        $this->hooks[$hook]['calls']++;
        $this->hooks[$hook]['listeners'] = max($this->hooks[$hook]['listeners'], $listeners);
    }

    public function timed(string $hook, ?string $owner, float $ms): void
    {
        if (! $this->enabled || ! isset($this->hooks[$hook])) {
            return;
        }

        $source = $owner ?? 'core';
        $this->hooks[$hook]['ms'] += $ms;
        $this->hooks[$hook]['owners'][$source] = ($this->hooks[$hook]['owners'][$source] ?? 0.0) + $ms;
    }

    public function report(): array
    {
        $hooks = array_values($this->hooks);
        usort($hooks, fn (array $a, array $b) => [$b['ms'], $b['calls']] <=> [$a['ms'], $a['calls']]);

        return [
            'hooks' => $hooks,
            'calls' => array_sum(array_column($hooks, 'calls')),
            'ms' => array_sum(array_column($hooks, 'ms')),
        ];
    }
}
