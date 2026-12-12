<?php

declare(strict_types=1);

namespace App\Core\Transfer;

/**
 * The open export format (docs/export-format.schema.json): a ZIP with manifest.json, one JSON Lines
 * file per collection (one record per line, in the order below) and the media files under media/.
 */
final class ExportFormat
{
    public const NAME = 'qalam-export';

    public const VERSION = 1;

    public const MANIFEST = 'manifest.json';

    public const MEDIA_DIR = 'media/';

    /** Collections in the order they are written and read: everything a record points to comes before it. */
    public const COLLECTIONS = [
        'users', 'categories', 'tags', 'content_types', 'field_groups', 'taxonomies', 'terms', 'media', 'posts', 'menus', 'settings',
    ];

    /** Settings groups that describe this installation rather than the site, never exported or imported. */
    public const PRIVATE_GROUPS = ['updates', 'onboarding', 'market', 'site', 'search', 'maintenance', 'installer', 'integrity'];

    /** Setting keys (at any depth) that hold passwords, keys or tokens: left out of the export entirely. */
    public const SECRET = '/(password|passwd|secret|token|api_?key|private|recovery|credential|app_authentication|webhook_url)/i';

    public static function file(string $collection): string
    {
        return $collection.'.jsonl';
    }

    public static function isSecret(string $key): bool
    {
        return (bool) preg_match(self::SECRET, $key);
    }

    /** The value without any key that holds a secret, at any depth. */
    public static function withoutSecrets(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $clean = [];

        foreach ($value as $key => $item) {
            if (is_string($key) && self::isSecret($key)) {
                continue;
            }

            $clean[$key] = self::withoutSecrets($item);
        }

        return $clean;
    }

    public static function privateSetting(string $group, string $key): bool
    {
        return in_array($group, self::PRIVATE_GROUPS, true) || self::isSecret($key) || self::isSecret($group);
    }
}
