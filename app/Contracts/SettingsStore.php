<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Site settings, stored as "group.key" => value.
 *
 * Stable public API: its methods and their meaning change only in a major release of Qalam (SemVer).
 * Plugins type-hint this interface and resolve it from the container (app(SettingsStore::class)); a plugin may
 * bind its own implementation in its register step.
 */
interface SettingsStore
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): void;

    /** @param array<string, mixed> $values "group.key" => value */
    public function setMany(array $values): void;

    /** @return array<string, mixed> key => value of one group */
    public function group(string $group): array;

    /** Forgets the cached copy, so the next read comes from the database. */
    public function flush(): void;
}
