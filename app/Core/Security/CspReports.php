<?php

declare(strict_types=1);

namespace App\Core\Security;

use Illuminate\Support\Facades\File;
use Throwable;

/**
 * What the Content Security Policy blocked (or would block, in report mode), grouped by directive, blocked
 * source and page, so the security page can show what to fix before the policy is enforced.
 */
final class CspReports
{
    private const MAX = 100;

    public static function path(): string
    {
        return storage_path('app/qalam/csp-reports.json');
    }

    public static function record(array $report): void
    {
        $report = $report['csp-report'] ?? ($report[0]['body'] ?? $report['body'] ?? $report);

        if (! is_array($report)) {
            return;
        }

        $directive = self::clip($report['effective-directive'] ?? $report['effectiveDirective'] ?? $report['violated-directive'] ?? '', 60);
        $blocked = self::clip($report['blocked-uri'] ?? $report['blockedURL'] ?? '', 200);
        $page = self::clip((string) (parse_url((string) ($report['document-uri'] ?? $report['documentURL'] ?? ''), PHP_URL_PATH) ?: '/'), 200);

        if ($directive === '') {
            return;
        }

        $key = hash('sha1', $directive.'|'.$blocked.'|'.$page);

        try {
            $all = self::all();
            $entry = $all[$key] ?? ['directive' => $directive, 'blocked' => $blocked, 'page' => $page, 'count' => 0];
            $entry['count']++;
            $entry['last'] = now()->getTimestamp();
            $all[$key] = $entry;
            uasort($all, fn (array $a, array $b) => $b['last'] <=> $a['last']);

            File::ensureDirectoryExists(dirname(self::path()));
            File::put(self::path(), (string) json_encode(array_slice($all, 0, self::MAX, true)), true);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array<string, array{directive: string, blocked: string, page: string, count: int, last: int}> */
    public static function all(): array
    {
        $data = json_decode((string) @file_get_contents(self::path()), true);

        return is_array($data) ? array_filter($data, 'is_array') : [];
    }

    public static function clear(): void
    {
        @unlink(self::path());
    }

    private static function clip(mixed $value, int $length): string
    {
        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', is_scalar($value) ? (string) $value : '')), 0, $length);
    }
}
