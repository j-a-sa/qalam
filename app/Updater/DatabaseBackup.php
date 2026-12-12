<?php

declare(strict_types=1);

namespace App\Updater;

use App\Plugins\Hooks;
use Generator;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Database backup for updates and the demo snapshot, without mysqldump (shared hosts rarely allow exec).
 *
 * SQLite: a copy of the database file. MySQL/MariaDB: a dump made of statements that each end with
 * DELIMITER at the end of a line (PDO::quote escapes newlines inside values, so a value never ends a line),
 * followed by END_MARKER so a truncated dump is recognised. Restoring a dump also drops every table the
 * dump does not contain (e.g. created by the failed migration), otherwise the next attempt would fail.
 */
class DatabaseBackup
{
    public const CHUNK = 500;

    public const DELIMITER = ';--q';

    public const END_MARKER = '-- qalam-dump-end';

    public function __construct(private readonly ?string $connection = null) {}

    /** Whether backup() is expected to work for the current connection. */
    public function supported(): bool
    {
        $connection = $this->connection();

        return match ($connection->getDriverName()) {
            'sqlite' => (string) $connection->getConfig('database') !== ':memory:',
            'mysql', 'mariadb' => true,
            default => false,
        };
    }

    public function backup(string $file): bool
    {
        $connection = $this->connection();
        $driver = $connection->getDriverName();

        try {
            if ($driver === 'sqlite') {
                $database = (string) $connection->getConfig('database');

                if ($database === ':memory:' || ! is_file($database)) {
                    return false;
                }

                // Move anything still in the write-ahead log into the main file before copying it.
                try {
                    $connection->getPdo()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
                } catch (Throwable) {
                }

                if (! @copy($database, $file) || filesize($file) !== filesize($database)) {
                    throw new RuntimeException('Could not copy the SQLite database to '.basename($file));
                }

                @chmod($file, 0600);
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                $this->dumpMysql($file);
                @chmod($file, 0600);
            } else {
                return false;
            }
        } catch (Throwable $e) {
            report($e);
            @unlink($file);

            return false;
        }

        Hooks::doAction('system.database.backed_up', $file, $driver);

        return true;
    }

    /** Restores a backup made by backup(). Throws (and says why) instead of half-restoring silently. */
    public function restore(string $file): void
    {
        if (! is_file($file) || filesize($file) === 0) {
            throw new RuntimeException('database_backup_missing');
        }

        $connection = $this->connection();

        if ($connection->getDriverName() === 'sqlite' && self::isSqliteFile($file)) {
            $this->restoreSqliteFile($connection, $file);
        } else {
            $this->replay($file);
        }

        Hooks::doAction('system.database.restored', $file);
    }

    /** Runs a dump: drops the tables it does not know, then executes its statements. */
    public function replay(string $file): void
    {
        if (! self::isComplete($file)) {
            throw new RuntimeException('database_backup_incomplete');
        }

        $dumped = self::tablesInDump($file);

        if ($dumped === []) {
            throw new RuntimeException('database_backup_incomplete');
        }

        $pdo = $this->connection()->getPdo();
        $this->foreignKeys($pdo, false);

        try {
            foreach (self::extraTables($this->existingTables(), $dumped) as $table) {
                $this->exec($pdo, 'DROP TABLE IF EXISTS '.self::quoteIdentifier($table));
            }

            foreach (self::statements($file) as $statement) {
                $this->exec($pdo, $statement);
            }
        } catch (Throwable $e) {
            throw new RuntimeException('database_restore_failed: '.$e->getMessage(), 0, $e);
        } finally {
            try {
                $this->foreignKeys($pdo, true);
            } catch (Throwable) {
            }
        }
    }

    /** Tables present in the database but not in the dump: they must go before the dump is replayed. */
    public static function extraTables(array $existing, array $dumped): array
    {
        return array_values(array_diff($existing, $dumped));
    }

    /** Names of the tables a dump recreates. */
    public static function tablesInDump(string $file): array
    {
        $tables = [];
        $handle = self::open($file);

        while (($line = fgets($handle)) !== false) {
            if (preg_match('/^DROP TABLE IF EXISTS `((?:[^`]|``)+)`'.preg_quote(self::DELIMITER, '/').'$/', rtrim($line, "\r\n"), $m)) {
                $tables[] = str_replace('``', '`', $m[1]);
            }
        }

        fclose($handle);

        return $tables;
    }

    /**
     * The statements of a dump, without their delimiter.
     *
     * @return Generator<int, string>
     */
    public static function statements(string $file): Generator
    {
        $handle = self::open($file);
        $statement = '';

        try {
            while (($line = fgets($handle)) !== false) {
                $statement .= $line;

                if (str_ends_with(rtrim($line, "\r\n"), self::DELIMITER)) {
                    yield substr(rtrim($statement, "\r\n"), 0, -strlen(self::DELIMITER));
                    $statement = '';
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /** A dump is complete when it ends with END_MARKER. */
    public static function isComplete(string $file): bool
    {
        $size = @filesize($file);

        if (! $size) {
            return false;
        }

        $handle = self::open($file);
        fseek($handle, max(0, $size - 4096));
        $tail = rtrim((string) stream_get_contents($handle));
        fclose($handle);

        return str_ends_with($tail, self::END_MARKER);
    }

    public static function dropAndCreate(string $table, string $create): string
    {
        return 'DROP TABLE IF EXISTS '.self::quoteIdentifier($table).self::DELIMITER."\n".$create.self::DELIMITER."\n";
    }

    /** @param  callable(string): string  $quote  quotes a value (PDO::quote) */
    public static function insertStatement(string $table, array $rows, callable $quote): string
    {
        $columns = implode(',', array_map(self::quoteIdentifier(...), array_keys($rows[0])));
        $values = array_map(
            fn (array $row) => '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $quote((string) $v), $row)).')',
            $rows,
        );

        return 'INSERT INTO '.self::quoteIdentifier($table).' ('.$columns.') VALUES '.implode(',', $values).self::DELIMITER."\n";
    }

    public static function quoteIdentifier(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    private static function isSqliteFile(string $file): bool
    {
        $handle = @fopen($file, 'rb');

        if ($handle === false) {
            return false;
        }

        $head = (string) fread($handle, 16);
        fclose($handle);

        return $head === "SQLite format 3\0";
    }

    /** @return resource */
    private static function open(string $file)
    {
        $handle = @fopen($file, 'rb');

        if ($handle === false) {
            throw new RuntimeException('database_backup_missing');
        }

        return $handle;
    }

    private function connection(): Connection
    {
        return DB::connection($this->connection);
    }

    private function restoreSqliteFile(Connection $connection, string $file): void
    {
        $database = (string) $connection->getConfig('database');

        if ($database === ':memory:') {
            throw new RuntimeException('database_restore_failed: in-memory database');
        }

        DB::disconnect($this->connection);

        // A write-ahead log of the failed attempt would be replayed on top of the restored file.
        foreach (['-wal', '-shm', '-journal'] as $suffix) {
            if (is_file($database.$suffix)) {
                @unlink($database.$suffix);
            }
        }

        if (! @copy($file, $database)) {
            throw new RuntimeException('database_restore_failed: could not write '.basename($database));
        }
    }

    private function existingTables(): array
    {
        $connection = $this->connection();
        $pdo = $connection->getPdo();

        $sql = $connection->getDriverName() === 'sqlite'
            ? "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
            : "SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'";

        return array_map(fn (array $row) => (string) $row[0], $pdo->query($sql)->fetchAll(PDO::FETCH_NUM));
    }

    private function foreignKeys(PDO $pdo, bool $enabled): void
    {
        $pdo->exec($this->connection()->getDriverName() === 'sqlite'
            ? 'PRAGMA foreign_keys = '.($enabled ? 'ON' : 'OFF')
            : 'SET FOREIGN_KEY_CHECKS='.($enabled ? '1' : '0'));
    }

    private function exec(PDO $pdo, string $sql): void
    {
        if ($pdo->exec($sql) === false) {
            throw new RuntimeException(implode(' ', array_filter((array) $pdo->errorInfo())));
        }
    }

    private function dumpMysql(string $file): void
    {
        $pdo = $this->connection()->getPdo();
        $handle = @fopen($file, 'wb');

        if ($handle === false) {
            throw new RuntimeException('Could not create '.basename($file));
        }

        $write = function (string $data) use ($handle, $file) {
            if (fwrite($handle, $data) !== strlen($data)) {
                throw new RuntimeException('Could not write '.basename($file).' (disk full?)');
            }
        };

        $snapshot = false;

        try {
            try {
                $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $snapshot = $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT') !== false;
            } catch (\Throwable) {
                $snapshot = false;
            }

            foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as [$table]) {
                $create = $pdo->query('SHOW CREATE TABLE '.self::quoteIdentifier($table))->fetch(PDO::FETCH_NUM)[1];
                $write(self::dropAndCreate($table, $create));

                $offset = 0;

                do {
                    $rows = $pdo->query('SELECT * FROM '.self::quoteIdentifier($table).' LIMIT '.self::CHUNK.' OFFSET '.$offset)->fetchAll(PDO::FETCH_ASSOC);

                    if ($rows !== []) {
                        $write(self::insertStatement($table, $rows, fn (string $v) => $pdo->quote($v)));
                    }

                    $offset += self::CHUNK;
                } while (count($rows) === self::CHUNK);
            }

            $write(self::END_MARKER."\n");
        } finally {
            if ($snapshot) {
                try {
                    $pdo->exec('COMMIT');
                } catch (\Throwable) {
                }
            }

            fclose($handle);
        }
    }
}
