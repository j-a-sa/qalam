<?php

namespace QalamCache;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rows that only pile up: unsaved editor drafts nobody came back to, finished maintenance-tool runs,
 * failed queue jobs, finished job batches and expired sessions. The activity log is never touched:
 * it is the site's audit trail, kept for as long as staff want it.
 */
final class DatabaseCleanup
{
    /** @return array<string, int> how many rows each kind would remove */
    public static function counts(): array
    {
        return array_map(fn (?Builder $query) => $query?->count() ?? 0, self::queries());
    }

    /** @return array<string, int> how many rows each kind removed */
    public static function run(): array
    {
        $removed = [];

        foreach (self::queries() as $kind => $query) {
            $removed[$kind] = 0;

            if (! $query) {
                continue;
            }

            do {
                $ids = (clone $query)->limit(500)->pluck('id')->all();

                if ($ids !== []) {
                    $removed[$kind] += DB::table(self::TABLES[$kind])->whereIn('id', $ids)->delete();
                }
            } while (count($ids) === 500);
        }

        return $removed;
    }

    private const TABLES = [
        'autosaves' => 'post_autosaves',
        'tool_runs' => 'tool_runs',
        'failed_jobs' => 'failed_jobs',
        'job_batches' => 'job_batches',
        'sessions' => 'sessions',
    ];

    /** @return array<string, Builder|null> null where the table is missing */
    private static function queries(): array
    {
        $table = fn (string $kind) => Schema::hasTable(self::TABLES[$kind]) ? DB::table(self::TABLES[$kind]) : null;

        return [
            'autosaves' => $table('autosaves')?->where('updated_at', '<', now()->subDays(30)),
            'tool_runs' => $table('tool_runs')?->where('status', '!=', 'running')->where('created_at', '<', now()->subDays(90)),
            'failed_jobs' => $table('failed_jobs')?->where('failed_at', '<', now()->subDays(30)),
            'job_batches' => $table('job_batches')?->whereNotNull('finished_at')->where('finished_at', '<', now()->subDays(30)->getTimestamp()),
            'sessions' => $table('sessions')?->where('last_activity', '<', now()->subMinutes(max(1, (int) config('session.lifetime', 120)))->getTimestamp()),
        ];
    }
}
