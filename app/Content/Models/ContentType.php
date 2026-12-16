<?php

declare(strict_types=1);

namespace App\Content\Models;

use App\Content\ContentTypes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class ContentType extends Model
{
    public const RESERVED = ['post', 'page', 'blog', 'category', 'tag', 'author', 'search', 'admin', 'feed', 'sitemap', 'robots', 'download', 'downloads', 'book', 'members', 'llms', 'api', 'storage', 'livewire', 'filament', 'qalam-entry'];

    public const SUPPORTS = ['editor', 'excerpt', 'thumbnail', 'categories', 'tags', 'revisions'];

    public const DEFAULT_SUPPORTS = ['editor', 'excerpt', 'thumbnail', 'revisions'];

    protected $table = 'qalam_content_types';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['has_archive' => 'boolean', 'is_active' => 'boolean', 'per_page' => 'integer', 'supports' => 'array'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::deleted(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::saved(fn () => ContentTypes::forget());
        static::deleted(fn () => ContentTypes::forget());
    }

    public function allows(string $feature): bool
    {
        $supports = $this->getAttribute('supports');

        return in_array($feature, is_array($supports) ? $supports : self::DEFAULT_SUPPORTS, true);
    }

    public function isRegistered(): bool
    {
        return (bool) ($this->attributes['registered'] ?? false);
    }

    public function templates(): array
    {
        $templates = $this->attributes['templates'] ?? null;

        return is_array($templates) ? $templates : [];
    }

    protected function name(): Attribute
    {
        return Attribute::get(fn ($value) => $this->label('name', $value));
    }

    protected function plural(): Attribute
    {
        return Attribute::get(fn ($value) => $this->label('plural', $value));
    }

    protected function description(): Attribute
    {
        return Attribute::get(fn ($value) => $this->label('description', $value));
    }

    private function label(string $key, mixed $value): mixed
    {
        $labels = $this->attributes['labels'] ?? null;
        $label = is_array($labels) ? ($labels[$key] ?? $value) : $value;

        if (! is_array($label)) {
            return $label;
        }

        return $label[app()->getLocale()] ?? $label['en'] ?? (reset($label) ?: null);
    }
}
