<?php

use App\Updater\DatabaseBackup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/qalam-dbbackup-'.uniqid();
    File::ensureDirectoryExists($this->dir);
});

afterEach(function () {
    foreach (['backup_file', 'backup_memory'] as $name) {
        DB::purge($name);
    }

    File::deleteDirectory($this->dir);
});

function backupConnection(string $name, string $database): \Illuminate\Database\Connection
{
    config(["database.connections.{$name}" => ['driver' => 'sqlite', 'database' => $database, 'prefix' => '', 'foreign_key_constraints' => true]]);
    DB::purge($name);

    return DB::connection($name);
}

function tableNames(\Illuminate\Database\Connection $db): array
{
    return collect($db->select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"))->pluck('name')->all();
}

it('round-trips an SQLite database file, dropping tables a failed migration created', function () {
    $file = $this->dir.'/site.sqlite';
    touch($file);
    $db = backupConnection('backup_file', $file);
    $db->statement('CREATE TABLE posts (id INTEGER PRIMARY KEY, title TEXT)');
    $db->statement('CREATE TABLE migrations (id INTEGER PRIMARY KEY, migration TEXT)');
    $db->table('posts')->insert(['title' => 'before']);
    $db->table('migrations')->insert(['migration' => '0001_create_posts']);

    $backup = new DatabaseBackup('backup_file');

    expect($backup->supported())->toBeTrue()
        ->and($backup->backup($this->dir.'/backup.sql'))->toBeTrue();

    // The failed migration: a new table, a recorded migration, changed data.
    $db->statement('CREATE TABLE widgets (id INTEGER PRIMARY KEY)');
    $db->table('migrations')->insert(['migration' => '0002_create_widgets']);
    $db->table('posts')->update(['title' => 'after']);

    $backup->restore($this->dir.'/backup.sql');
    $db = DB::connection('backup_file');

    expect(tableNames($db))->toBe(['migrations', 'posts'])
        ->and($db->table('posts')->value('title'))->toBe('before')
        ->and($db->table('migrations')->pluck('migration')->all())->toBe(['0001_create_posts']);
});

it('replays a dump, first dropping tables the dump does not contain', function () {
    $db = backupConnection('backup_memory', ':memory:');
    $db->statement('CREATE TABLE posts (id INTEGER PRIMARY KEY, title TEXT)');
    $db->table('posts')->insert(['title' => 'changed']);
    $db->statement('CREATE TABLE widgets (id INTEGER PRIMARY KEY)'); // left behind by the failed migration

    $quote = fn (string $v) => $db->getPdo()->quote($v);
    File::put($this->dir.'/dump.sql',
        DatabaseBackup::dropAndCreate('posts', "CREATE TABLE `posts` (\n  `id` INTEGER PRIMARY KEY,\n  `title` TEXT\n)")
        .DatabaseBackup::insertStatement('posts', [['id' => 1, 'title' => "it's\nfine;--q"], ['id' => 2, 'title' => null]], $quote)
        .DatabaseBackup::END_MARKER."\n");

    (new DatabaseBackup('backup_memory'))->restore($this->dir.'/dump.sql');

    expect(tableNames($db))->toBe(['posts'])
        ->and($db->table('posts')->orderBy('id')->pluck('title')->all())->toBe(["it's\nfine;--q", null]);
})->skip(fn () => ! extension_loaded('pdo_sqlite'));

it('refuses a truncated dump without touching the database', function () {
    $db = backupConnection('backup_memory', ':memory:');
    $db->statement('CREATE TABLE widgets (id INTEGER PRIMARY KEY)');
    File::put($this->dir.'/dump.sql', "DROP TABLE IF EXISTS `posts`;--q\nCREATE TABLE `posts` (\n  `id` INTEGER");

    expect(fn () => (new DatabaseBackup('backup_memory'))->restore($this->dir.'/dump.sql'))->toThrow(RuntimeException::class, 'database_backup_incomplete')
        ->and(tableNames($db))->toBe(['widgets']);
});

it('fails loudly when the backup file is missing or a statement fails', function () {
    $db = backupConnection('backup_memory', ':memory:');

    expect(fn () => (new DatabaseBackup('backup_memory'))->restore($this->dir.'/missing.sql'))->toThrow(RuntimeException::class, 'database_backup_missing');

    File::put($this->dir.'/bad.sql', "DROP TABLE IF EXISTS `posts`;--q\nTHIS IS NOT SQL;--q\n".DatabaseBackup::END_MARKER."\n");

    expect(fn () => (new DatabaseBackup('backup_memory'))->restore($this->dir.'/bad.sql'))->toThrow(RuntimeException::class, 'database_restore_failed');
});

it('generates MySQL dump statements that parse back unchanged', function () {
    $quote = fn (string $v) => "'".str_replace(['\\', "'", "\n"], ['\\\\', "\\'", '\\n'], $v)."'"; // like PDO_mysql::quote
    $create = "CREATE TABLE `we``ird` (\n  `id` bigint unsigned NOT NULL AUTO_INCREMENT,\n  PRIMARY KEY (`id`)\n) ENGINE=InnoDB";
    $dump = DatabaseBackup::dropAndCreate('we`ird', $create)
        .DatabaseBackup::insertStatement('we`ird', [['id' => 1, 'note' => "a\nb;--q"], ['id' => 2, 'note' => null]], $quote)
        .DatabaseBackup::END_MARKER."\n";
    File::put($this->dir.'/dump.sql', $dump);

    expect(DatabaseBackup::tablesInDump($this->dir.'/dump.sql'))->toBe(['we`ird'])
        ->and(iterator_to_array(DatabaseBackup::statements($this->dir.'/dump.sql'), false))->toBe([
            'DROP TABLE IF EXISTS `we``ird`',
            $create,
            "INSERT INTO `we``ird` (`id`,`note`) VALUES ('1','a\\nb;--q'),('2',NULL)",
        ])
        ->and(DatabaseBackup::isComplete($this->dir.'/dump.sql'))->toBeTrue()
        ->and(DatabaseBackup::extraTables(['posts', 'widgets', 'we`ird'], ['posts', 'we`ird']))->toBe(['widgets']);
});

it('reports in-memory SQLite as not backed up', function () {
    expect((new DatabaseBackup)->supported())->toBeFalse()
        ->and((new DatabaseBackup)->backup($this->dir.'/x.sql'))->toBeFalse();
});
