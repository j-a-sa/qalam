<?php

declare(strict_types=1);

namespace App\Content\Models;

use App\Content\ContentTypes;
use Illuminate\Database\Eloquent\Model;

class FieldGroup extends Model
{
    public const TYPES = ['text', 'textarea', 'richtext', 'number', 'url', 'link', 'email', 'date', 'time', 'select', 'checkbox', 'image', 'gallery', 'file', 'color', 'repeater', 'relationship', 'flexible', 'map'];

    /** Field types a repeater row can hold. */
    public const SUBTYPES = ['text', 'textarea', 'number', 'url', 'link', 'email', 'date', 'time', 'select', 'checkbox', 'image', 'file', 'color'];

    protected $table = 'qalam_field_groups';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['locations' => 'array', 'fields' => 'array', 'show_on_frontend' => 'boolean', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::deleted(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::saved(fn () => ContentTypes::forget());
        static::deleted(fn () => ContentTypes::forget());
    }

    public static function options(?string $text): array
    {
        return collect(preg_split('/\r\n|\r|\n/', (string) $text))->map(fn ($line) => trim($line))->filter()
            ->mapWithKeys(function (string $line) {
                [$value, $label] = str_contains($line, '|') ? array_map('trim', explode('|', $line, 2)) : [$line, $line];

                return [$value => $label];
            })->all();
    }
}
