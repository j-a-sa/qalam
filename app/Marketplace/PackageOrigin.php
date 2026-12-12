<?php

declare(strict_types=1);

namespace App\Marketplace;

use Throwable;
use ZipArchive;

/**
 * Tells whether an uploaded plugin or theme ZIP is a signed release: its SHA-256 matches the current
 * version of the same slug and type on Qalam Market or an extra source, whose signature verifies.
 */
class PackageOrigin
{
    public const SIGNED = 'signed';

    public const UNSIGNED = 'unsigned';

    public const UNKNOWN = 'unknown';

    public function __construct(private readonly MarketSources $sources) {}

    /**
     * Checks Qalam Market and every extra source. UNKNOWN when no source signed it and at least one could not be reached.
     *
     * @return array{state: string, slug: ?string, version: ?string, source: ?string}
     */
    public function check(string $zip, string $type): array
    {
        $manifest = self::manifest($zip, $type);
        $slug = is_string($manifest['slug'] ?? null) ? $manifest['slug'] : null;
        $version = is_scalar($manifest['version'] ?? null) ? (string) $manifest['version'] : null;
        $result = ['state' => self::UNSIGNED, 'slug' => $slug, 'version' => $version, 'source' => null];

        if ($slug === null || preg_match('/^[a-z0-9][a-z0-9\-]{1,63}$/', $slug) !== 1) {
            return $result;
        }

        $sha = (string) hash_file('sha256', $zip);
        $unreachable = false;

        foreach ($this->sources->all() as $key => $source) {
            $entry = $this->sources->client($key)->item($slug);

            if (isset($entry['error'])) {
                $unreachable = $unreachable || $entry['error'] !== 'not_found';

                continue;
            }

            if ($this->signs($entry, $type, $zip, $sha, $key)) {
                return ['state' => self::SIGNED, 'source' => $source['name']] + $result;
            }
        }

        return $unreachable ? ['state' => self::UNKNOWN] + $result : $result;
    }

    private function signs(array $entry, string $type, string $zip, string $sha, string $source): bool
    {
        $release = is_array($entry['version'] ?? null) ? $entry['version'] : [];
        $sha256 = (string) ($release['sha256'] ?? '');
        $signature = (string) ($release['signature'] ?? '');

        if (($entry['type'] ?? null) !== $type || $sha256 === '' || $signature === '' || ! hash_equals(strtolower($sha256), $sha)) {
            return false;
        }

        try {
            return $this->sources->verifier($source)->verify($zip, $sha256, $signature);
        } catch (Throwable) {
            return false;
        }
    }

    /** The plugin.json or theme.json at the root of the ZIP or inside its single top folder. */
    public static function manifest(string $zip, string $type): array
    {
        $archive = new ZipArchive;

        if (! is_file($zip) || $archive->open($zip, ZipArchive::RDONLY) !== true) {
            return [];
        }

        $file = $type === 'theme' ? 'theme.json' : 'plugin.json';
        $found = null;

        for ($i = 0; $i < min($archive->numFiles, 20000); $i++) {
            $name = (string) $archive->getNameIndex($i);

            if (preg_match('#^([^/]+/)?'.preg_quote($file, '#').'$#', $name) === 1 && ($found === null || strlen($name) < strlen($found))) {
                $found = $name;
            }
        }

        $stat = $found !== null ? $archive->statName($found) : false;
        $json = $stat !== false && ($stat['size'] ?? 0) <= 65536 ? $archive->getFromName($found) : false;
        $archive->close();
        $data = is_string($json) ? json_decode($json, true) : null;

        return is_array($data) ? $data : [];
    }
}
