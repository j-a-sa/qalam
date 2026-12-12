<?php

declare(strict_types=1);

namespace App\Core\Backup;

use App\Core\Settings\Settings;
use App\Core\System\InstallId;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * What belongs to this installation rather than to the site's content: the install id, the
 * update history, update and market bookkeeping (the market connection belongs to this site), the
 * maintenance bypass token, the backup settings and the cloud storage plugin's settings. A restore of a package from
 * another site keeps these as they were here.
 */
final class SiteIdentity
{
    public const TABLES = ['update_history'];

    public const GROUPS = ['market', 'updates', 'backups'];

    public const KEYS = ['plugin' => ['qalam-backup'], 'maintenance' => ['bypass_token'], 'site' => ['install_id']];

    /** A stable, non-reversible fingerprint of this installation, or null when the install id cannot be read. */
    public static function fingerprint(): ?string
    {
        try {
            $id = app(InstallId::class)->get();
        } catch (Throwable) {
            return null;
        }

        return filled($id) ? hash('sha256', 'qalam-backup-install|'.$id) : null;
    }

    public static function preserved(string $group, string $key): bool
    {
        return in_array($group, self::GROUPS, true) || in_array($key, self::KEYS[$group] ?? [], true);
    }

    public static function capture(): array
    {
        $tables = [];

        foreach (self::TABLES as $table) {
            $tables[$table] = Schema::hasTable($table) ? DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all() : null;
        }

        $settings = Schema::hasTable('settings')
            ? DB::table('settings')->get()->map(fn ($row) => (array) $row)->filter(fn ($row) => self::preserved((string) $row['group'], (string) $row['key']))->values()->all()
            : null;

        return ['tables' => $tables, 'settings' => $settings];
    }

    public static function restore(array $snapshot): void
    {
        DB::transaction(function () use ($snapshot) {
            foreach ($snapshot['tables'] as $table => $rows) {
                if ($rows === null || ! Schema::hasTable($table)) {
                    continue;
                }

                DB::table($table)->delete();
                self::insert($table, $rows);
            }

            if ($snapshot['settings'] !== null && Schema::hasTable('settings')) {
                $ids = DB::table('settings')->get(['id', 'group', 'key'])
                    ->filter(fn ($row) => self::preserved((string) $row->group, (string) $row->key))
                    ->pluck('id')
                    ->all();

                foreach (array_chunk($ids, 200) as $chunk) {
                    DB::table('settings')->whereIn('id', $chunk)->delete();
                }

                self::insert('settings', array_map(fn ($row) => array_diff_key($row, ['id' => true]), $snapshot['settings']));
            }
        });

        app(Settings::class)->flush();
    }

    private static function insert(string $table, array $rows): void
    {
        $columns = array_flip(Schema::getColumnListing($table));

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table($table)->insert(array_map(fn ($row) => array_intersect_key($row, $columns), $chunk));
        }
    }
}
