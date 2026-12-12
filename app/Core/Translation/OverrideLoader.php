<?php

declare(strict_types=1);

namespace App\Core\Translation;

use Illuminate\Contracts\Translation\Loader;

/** Wraps Laravel's language-file loader and lays the site owner's text overrides on top. */
final class OverrideLoader implements Loader
{
    public function __construct(private readonly Loader $inner) {}

    public function load($locale, $group, $namespace = null): array
    {
        $lines = $this->inner->load($locale, $group, $namespace);

        if ($group === '*') {
            return $lines;
        }

        $overrides = Overrides::group((string) $locale, (string) $group, $namespace);

        return $overrides === [] ? $lines : array_replace_recursive($lines, $overrides);
    }

    public function addNamespace($namespace, $hint): void
    {
        $this->inner->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path): void
    {
        $this->inner->addJsonPath($path);
    }

    public function namespaces(): array
    {
        return $this->inner->namespaces();
    }

    public function __call(string $method, array $arguments): mixed
    {
        return $this->inner->{$method}(...$arguments);
    }
}
