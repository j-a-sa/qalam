<?php

declare(strict_types=1);

namespace App\Plugins;

use InvalidArgumentException;

final class PluginManifest
{
    public function __construct(
        public readonly string $slug,
        public readonly string $path,
        public readonly array $data,
    ) {}

    public static function fromDirectory(string $path): self
    {
        $file = $path.'/plugin.json';
        $slug = basename($path);

        if (! preg_match('/^[a-z0-9][a-z0-9\-]{1,63}$/', $slug) || ! is_file($file)) {
            throw new InvalidArgumentException("Invalid plugin directory [{$slug}].");
        }

        $data = json_decode((string) file_get_contents($file), true);

        if (! is_array($data) || empty($data['class']) || empty($data['namespace']) || empty($data['version'])) {
            throw new InvalidArgumentException("Invalid plugin.json in [{$slug}].");
        }

        if (! preg_match('/^[A-Z][A-Za-z0-9_]*(\\\\[A-Z][A-Za-z0-9_]*)*\\\\$/', $data['namespace']) || ! str_starts_with($data['class'], $data['namespace'])) {
            throw new InvalidArgumentException("Invalid namespace or class in [{$slug}].");
        }

        return new self($slug, $path, $data);
    }

    public function name(?string $locale = null): string
    {
        return $this->localized($this->data['name'] ?? $this->slug, $locale);
    }

    public function description(?string $locale = null): string
    {
        return $this->localized($this->data['description'] ?? '', $locale);
    }

    public function version(): string
    {
        return (string) $this->data['version'];
    }

    public function author(): string
    {
        return (string) ($this->data['author'] ?? '');
    }

    public function className(): string
    {
        return (string) $this->data['class'];
    }

    public function namespace(): string
    {
        return (string) $this->data['namespace'];
    }

    public function requires(): array
    {
        return (array) ($this->data['requires'] ?? []);
    }

    public function settingsSchema(): array
    {
        $fields = $this->settingsFile()['fields'] ?? null;

        return is_array($fields) ? $fields : [];
    }

    public function settingsSections(): array
    {
        $sections = $this->settingsFile()['sections'] ?? null;

        return is_array($sections) ? array_filter($sections, 'is_array') : [];
    }

    private function settingsFile(): array
    {
        $file = $this->path.'/settings.json';

        if (! is_file($file)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : [];
    }

    private function localized(mixed $value, ?string $locale): string
    {
        if (is_array($value)) {
            $locale ??= app()->getLocale();

            return (string) ($value[$locale] ?? $value['en'] ?? reset($value) ?: '');
        }

        return (string) $value;
    }
}
