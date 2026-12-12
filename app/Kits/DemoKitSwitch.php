<?php

declare(strict_types=1);

namespace App\Kits;

use Illuminate\Support\Facades\File;

/**
 * On the public demo a visitor's "apply kit" is only a request: the scheduler resets the demo to its
 * snapshot and applies the kit a minute later (qalam:demo --switch-kit), at most once every few minutes.
 * Kept in a file outside the database and the snapshot, so a reset neither loses nor replays it.
 */
class DemoKitSwitch
{
    public const COOLDOWN_SECONDS = 300;

    public function path(): string
    {
        return storage_path('app/qalam/demo-kit.json');
    }

    public function state(): array
    {
        $state = File::exists($this->path()) ? json_decode((string) File::get($this->path()), true) : null;

        return (is_array($state) ? $state : []) + ['request' => null, 'switched_at' => 0, 'current' => null];
    }

    /** Seconds until another switch may be requested (0 when it may be requested now). */
    public function wait(): int
    {
        $state = $this->state();

        return $state['request'] !== null ? self::COOLDOWN_SECONDS : max(0, (int) $state['switched_at'] + self::COOLDOWN_SECONDS - time());
    }

    public function request(string $slug): bool
    {
        if ($this->wait() > 0) {
            return false;
        }

        $this->write(['request' => $slug] + $this->state());

        return true;
    }

    public function take(): ?string
    {
        $state = $this->state();

        if ($state['request'] === null) {
            return null;
        }

        $this->write(['request' => null] + $state);

        return (string) $state['request'];
    }

    public function switched(?string $slug): void
    {
        $this->write(['current' => $slug, 'switched_at' => $slug === null ? 0 : time()] + $this->state());
    }

    private function write(array $state): void
    {
        File::ensureDirectoryExists(dirname($this->path()));
        File::put($this->path(), json_encode($state));
    }
}
