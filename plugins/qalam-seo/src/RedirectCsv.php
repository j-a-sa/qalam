<?php

namespace QalamSeo;

use QalamSeo\Models\Redirect;
use Throwable;

/**
 * Redirects to and from CSV: one rule per line as from,to[,status] (301, 302 or 410), with or
 * without a header row. Exports from Yoast, Rank Math and the Redirection plugin use this order.
 * Full URLs are accepted for "from" (only the path is kept); regex rules are not imported.
 */
final class RedirectCsv
{
    public const MAX_LINES = 5000;

    /** @return array{imported: int, skipped: int} */
    public static function import(string $csv, bool $overwrite = false): array
    {
        $imported = $skipped = 0;
        $lines = preg_split('/\r\n|\r|\n/', ltrim($csv, "\xEF\xBB\xBF")) ?: [];

        foreach (array_slice($lines, 0, self::MAX_LINES) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }

            $row = array_map(fn ($v) => trim((string) $v), str_getcsv($line, str_contains($line, ';') && ! str_contains($line, ',') ? ';' : ','));
            [$from, $to, $status] = [$row[0] ?? '', $row[1] ?? '', (int) ($row[2] ?? 301)];

            if ($i === 0 && ! str_starts_with($from, '/') && ! preg_match('~^https?://~i', $from)) {
                continue;
            }

            $status = in_array($status, [301, 302, 410], true) ? $status : 301;
            $path = Redirect::normalize($from);

            if ($path === '/' || ($status !== 410 && $to === '') || mb_strlen($path) > 500 || mb_strlen($to) > 1000) {
                $skipped++;

                continue;
            }

            $existing = Redirect::query()->where('from_path', $path)->first();

            if ($existing && ! $overwrite) {
                $skipped++;

                continue;
            }

            try {
                ($existing ?? new Redirect)->fill(['from_path' => $path, 'to_url' => $status === 410 ? null : $to, 'status' => $status, 'is_active' => true, 'is_regex' => false])->save();
                $imported++;
            } catch (Throwable) {
                $skipped++;
            }
        }

        return ['imported' => $imported, 'skipped' => $skipped];
    }

    public static function export(): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['from', 'to', 'status', 'regex'], ',', '"', '');

        foreach (Redirect::query()->orderBy('id')->cursor() as $redirect) {
            fputcsv($out, [$redirect->from_path, (string) $redirect->to_url, $redirect->status, $redirect->is_regex ? '1' : '0'], ',', '"', '');
        }

        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return "\xEF\xBB\xBF".$csv;
    }
}
