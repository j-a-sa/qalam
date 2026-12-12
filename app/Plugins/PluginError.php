<?php

declare(strict_types=1);

namespace App\Plugins;

use Throwable;

final class PluginError
{
    public static function describe(Throwable $error, string $slug): string
    {
        [$file, $line] = self::locate($error, $slug);

        return $error->getMessage().' in '.self::relative($file).':'.$line;
    }

    public static function describeFatal(array $error, string $slug): string
    {
        return (string) ($error['message'] ?? '').' in '.self::relative((string) ($error['file'] ?? '')).':'.(int) ($error['line'] ?? 0);
    }

    public static function parse(?string $text): array
    {
        $text = trim((string) $text);

        if (preg_match('/^(.*) in ([^\s:]+(?:\.php|\.twig|\.json)):(\d+)$/s', $text, $match) === 1) {
            return ['message' => trim($match[1]), 'file' => $match[2], 'line' => (int) $match[3]];
        }

        return ['message' => $text, 'file' => null, 'line' => null];
    }

    private static function locate(Throwable $error, string $slug): array
    {
        $folder = self::normalize(base_path('plugins/'.$slug)).'/';

        if (str_starts_with(self::normalize($error->getFile()), $folder)) {
            return [$error->getFile(), $error->getLine()];
        }

        foreach ($error->getTrace() as $frame) {
            if (isset($frame['file'], $frame['line']) && str_starts_with(self::normalize((string) $frame['file']), $folder)) {
                return [(string) $frame['file'], (int) $frame['line']];
            }
        }

        return [$error->getFile(), $error->getLine()];
    }

    private static function relative(string $file): string
    {
        $base = self::normalize(base_path()).'/';
        $file = self::normalize($file);

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : basename($file);
    }

    private static function normalize(string $path): string
    {
        return rtrim(str_replace('\\', '/', $path), '/');
    }
}
