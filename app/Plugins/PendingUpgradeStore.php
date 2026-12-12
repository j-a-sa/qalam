<?php

declare(strict_types=1);

namespace App\Plugins;

use Illuminate\Support\Facades\File;
use RuntimeException;

final class PendingUpgradeStore
{
    public function path(): string
    {
        // Parallel test processes share storage/; give each its own file (as SafeMode does).
        $token = app()->runningUnitTests() ? getenv('TEST_TOKEN') : false;

        return storage_path('app/qalam/plugin-upgrades'.($token !== false && $token !== '' ? '-'.$token : '').'.json');
    }

    /** @return array<string, int> slug => time the new files were installed */
    public function all(): array
    {
        $file = $this->path();

        if (! is_file($file)) {
            return [];
        }

        $data = json_decode((string) @file_get_contents($file), true);

        return is_array($data) ? array_filter($data, fn ($v, $k) => is_string($k) && $k !== '', ARRAY_FILTER_USE_BOTH) : [];
    }

    /**
     * Read-modify-write of plugin-upgrades.json under an exclusive flock on a sidecar lock file, so
     * concurrent upgrades and the request finishing them never lose each other's changes.
     *
     * @param  callable(array<string, int>): array<string, int>  $change
     */
    public function mutate(callable $change): void
    {
        $file = $this->path();
        File::ensureDirectoryExists(dirname($file));
        $handle = @fopen($file.'.lock', 'c');

        if ($handle === false) {
            throw new RuntimeException('Could not open '.$file.'.lock');
        }

        try {
            // Blocks until the other writer is done (a few milliseconds of JSON I/O).
            @flock($handle, LOCK_EX);
            $this->write($change($this->all()));
        } finally {
            @flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function write(array $pending): void
    {
        $file = $this->path();

        if ($pending === []) {
            @unlink($file);

            return;
        }

        File::ensureDirectoryExists(dirname($file));

        if (@file_put_contents($file, json_encode($pending), LOCK_EX) === false) {
            throw new RuntimeException('Could not write '.$file);
        }
    }
}
