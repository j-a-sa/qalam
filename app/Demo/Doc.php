<?php

declare(strict_types=1);

namespace App\Demo;

final class Doc
{
    public static function make(array ...$blocks): array
    {
        return ['type' => 'doc', 'content' => array_values($blocks)];
    }

    public static function p(string ...$parts): array
    {
        return ['type' => 'paragraph', 'content' => self::inline($parts)];
    }

    public static function h(int $level, string $text): array
    {
        return ['type' => 'heading', 'attrs' => ['level' => $level], 'content' => [['type' => 'text', 'text' => $text]]];
    }

    public static function ul(string ...$items): array
    {
        return ['type' => 'bulletList', 'content' => array_map(fn (string $item) => ['type' => 'listItem', 'content' => [self::p($item)]], $items)];
    }

    public static function ol(string ...$items): array
    {
        return ['type' => 'orderedList', 'attrs' => ['start' => 1], 'content' => array_map(fn (string $item) => ['type' => 'listItem', 'content' => [self::p($item)]], $items)];
    }

    public static function quote(string $text): array
    {
        return ['type' => 'blockquote', 'content' => [self::p($text)]];
    }

    public static function code(string $text, string $language = 'bash'): array
    {
        return ['type' => 'codeBlock', 'attrs' => ['language' => $language], 'content' => [['type' => 'text', 'text' => $text]]];
    }

    /** Pass the upload path as $id so the URL is resolved from the disk at render time (survives a domain change). */
    public static function image(string $src, string $alt, ?string $id = null): array
    {
        return ['type' => 'image', 'attrs' => array_filter(['src' => $src, 'alt' => $alt, 'id' => $id], fn ($v) => $v !== null)];
    }

    public static function hr(): array
    {
        return ['type' => 'horizontalRule'];
    }

    private static function inline(array $parts): array
    {
        $nodes = [];

        foreach ($parts as $part) {
            if (str_starts_with($part, '**') && str_ends_with($part, '**') && strlen($part) > 4) {
                $nodes[] = ['type' => 'text', 'text' => substr($part, 2, -2), 'marks' => [['type' => 'bold']]];
            } elseif ($part !== '') {
                $nodes[] = ['type' => 'text', 'text' => $part];
            }
        }

        return $nodes;
    }
}
