<?php

declare(strict_types=1);

namespace App\Core\Media;

use App\Plugins\Hooks;
use finfo;

/**
 * One check for every upload into the media library: the type comes from the file's content, never from
 * its name or the browser, and SVG files are cleaned before they are kept.
 */
final class UploadGuard
{
    public const TYPES = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/svg+xml' => 'svg',
        'application/pdf' => 'pdf', 'video/mp4' => 'mp4', 'audio/mpeg' => 'mp3', 'application/zip' => 'zip',
        'application/msword' => 'doc', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    ];

    /** @return list<string> */
    public static function accepted(): array
    {
        $types = array_keys(self::TYPES);

        return array_values(array_intersect($types, (array) Hooks::applyTypedFilters('array', 'media.upload.types', $types)));
    }

    public static function mime(string $path): string
    {
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);

        if (in_array($mime, ['text/xml', 'application/xml', 'text/plain', 'image/svg'], true) && self::looksLikeSvg($path)) {
            return 'image/svg+xml';
        }

        return $mime;
    }

    public static function extension(string $mime): string
    {
        return self::TYPES[$mime] ?? 'bin';
    }

    /**
     * Checks the file at $path, cleaning it in place when it is an SVG. Returns its real type, or null
     * when the type is not accepted or the SVG cannot be cleaned (the caller removes the file).
     */
    public static function inspect(string $path): ?string
    {
        $mime = self::mime($path);

        if (! in_array($mime, self::accepted(), true)) {
            return null;
        }

        if ($mime === 'image/svg+xml') {
            $clean = SvgSanitizer::sanitize((string) file_get_contents($path));

            if ($clean === null || file_put_contents($path, $clean) === false) {
                return null;
            }
        }

        return $mime;
    }

    private static function looksLikeSvg(string $path): bool
    {
        $head = (string) file_get_contents($path, false, null, 0, 4096);

        return (bool) preg_match('/<svg[\s>]/i', $head);
    }
}
