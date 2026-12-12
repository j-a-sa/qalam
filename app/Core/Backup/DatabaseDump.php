<?php

declare(strict_types=1);

namespace App\Core\Backup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Database dump format 2: a header line, then exactly one statement per line, then a
 * footer with the statement count. Inside a statement line every backslash, line feed
 * and carriage return is escaped (\\, \n, \r), so no row value can ever start a new
 * statement. Restore reverses the escaping.
 */
final class DatabaseDump
{
    public const HEADER = '-- qalam-backup format=2';

    public const FOOTER = '-- qalam:eof statements=';

    private const ALLOWED = '/^(DROP TABLE IF EXISTS |CREATE TABLE |CREATE (UNIQUE )?INDEX |INSERT INTO )/i';

    public static function tables(): array
    {
        $connection = DB::connection();
        $prefix = $connection->getTablePrefix();
        $scoped = in_array($connection->getDriverName(), ['mysql', 'mariadb'], true);
        $database = (string) $connection->getDatabaseName();

        return collect(Schema::getTables())
            ->filter(fn ($table) => ! $scoped || ! isset($table['schema']) || $table['schema'] === null || $table['schema'] === $database)
            ->pluck('name')
            ->filter(fn ($name) => ! str_starts_with((string) $name, 'sqlite_'))
            ->filter(fn ($name) => $prefix === '' || str_starts_with((string) $name, $prefix))
            ->values()
            ->all();
    }

    public static function encode(string $statement): string
    {
        return strtr($statement, ['\\' => '\\\\', "\n" => '\\n', "\r" => '\\r']);
    }

    public static function decode(string $line): string
    {
        return strtr($line, ['\\\\' => '\\', '\\n' => "\n", '\\r' => "\r"]);
    }

    public static function write(string $file): int
    {
        $pdo = DB::connection()->getPdo();
        $driver = DB::connection()->getDriverName();
        $out = @fopen($file, 'w');

        if (! $out) {
            throw new RuntimeException(__('backups.cannot_write'));
        }

        $rows = 0;
        $statements = 0;
        $emit = function (string $sql) use ($out, &$statements) {
            fwrite($out, self::encode($sql)."\n");
            $statements++;
        };

        fwrite($out, self::HEADER.' driver='.$driver.' created='.now()->toIso8601String()."\n");

        $snapshot = false;

        if ($driver === 'mysql' || $driver === 'mariadb') {
            try {
                $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $snapshot = $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT') !== false;
            } catch (\Throwable) {
                $snapshot = false;
            }
        }

        foreach (self::tables() as $table) {
            $quoted = self::quoteName($table, $driver);
            $emit('DROP TABLE IF EXISTS '.$quoted);
            $emit(self::createStatement($table, $driver));

            $offset = 0;

            do {
                $chunk = DB::connection()->select('SELECT * FROM '.$quoted.' LIMIT 500 OFFSET '.$offset);

                foreach ($chunk as $row) {
                    $row = (array) $row;
                    $values = array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : $pdo->quote((string) $v)), array_values($row));
                    $columns = implode(', ', array_map(fn ($c) => self::quoteName($c, $driver), array_keys($row)));
                    $emit('INSERT INTO '.$quoted.' ('.$columns.') VALUES ('.implode(', ', $values).')');
                    $rows++;
                }

                $offset += 500;
            } while (count($chunk) === 500);

            foreach (self::indexStatements($table, $driver) as $index) {
                $emit($index);
            }
        }

        if ($snapshot) {
            try {
                $pdo->exec('COMMIT');
            } catch (\Throwable) {
            }
        }

        fwrite($out, self::FOOTER.$statements."\n");
        fclose($out);

        return $rows;
    }

    /**
     * Restores a dump. The whole file is validated first; nothing is dropped unless every
     * statement is complete and of an expected kind. On drivers with transactional DDL
     * (SQLite) the restore runs in a transaction, so a failure leaves the data untouched.
     */
    public static function restore(string $file): int
    {
        $count = self::each($file, fn () => null);

        if ($count === 0) {
            throw new RuntimeException(__('backups.invalid_backup'));
        }

        $connection = DB::connection();
        $transactional = in_array($connection->getDriverName(), ['sqlite', 'pgsql'], true);

        Schema::disableForeignKeyConstraints();

        try {
            if ($transactional) {
                $connection->beginTransaction();
            }

            self::each($file, fn (string $statement) => $connection->unprepared($statement));

            if ($transactional) {
                $connection->commit();
            }
        } catch (Throwable $e) {
            if ($transactional) {
                $connection->rollBack();
            }

            throw $e;
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return $count;
    }

    /**
     * Streams the statements of a dump to $callback, validating as it goes. Returns the
     * number of statements; throws on any malformed content.
     */
    public static function each(string $file, callable $callback): int
    {
        $in = @fopen($file, 'r');

        if (! $in) {
            throw new RuntimeException(__('backups.invalid_backup'));
        }

        try {
            $first = fgets($in);

            if ($first === false) {
                throw new RuntimeException(__('backups.invalid_backup'));
            }

            if (! str_starts_with($first, self::HEADER)) {
                self::invalid();
            }

            return self::eachV2($in, $callback);
        } finally {
            fclose($in);
        }
    }

    private static function eachV2($in, callable $callback): int
    {
        $count = 0;
        $footer = null;

        while (($line = fgets($in)) !== false) {
            // Raw CR/LF never occur inside an encoded statement, so trailing ones are line ends.
            $line = rtrim($line, "\r\n");

            if ($line === '') {
                continue;
            }

            if ($footer !== null) {
                self::invalid();
            }

            if (str_starts_with($line, self::FOOTER)) {
                $footer = substr($line, strlen(self::FOOTER));

                continue;
            }

            $statement = self::decode($line);
            self::check($statement);
            $callback($statement);
            $count++;
        }

        // A missing or wrong footer means the file was truncated or tampered with.
        if ($footer === null || ! ctype_digit($footer) || (int) $footer !== $count) {
            self::invalid();
        }

        return $count;
    }

    private static function check(string $statement): void
    {
        if (! preg_match(self::ALLOWED, ltrim($statement))) {
            self::invalid();
        }

        // Exactly one statement: a ";" outside string literals would let a crafted line
        // append e.g. "; INSERT INTO model_has_roles ..." after an allowed prefix.
        $backslashEscapes = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

        if (! self::singleStatement($statement, $backslashEscapes)) {
            self::invalid();
        }
    }

    /**
     * True when the SQL holds a single statement: every quoted string or identifier is
     * closed and no ";" appears outside them (one trailing ";" is tolerated).
     */
    public static function singleStatement(string $sql, bool $backslashEscapes): bool
    {
        $sql = rtrim($sql);

        if (str_ends_with($sql, ';')) {
            $sql = rtrim(substr($sql, 0, -1));
        }

        return self::scan($sql, $backslashEscapes, true);
    }

    private static function scan(string $sql, bool $backslashEscapes, bool $rejectTerminator): bool
    {
        $quote = null;
        $length = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];

            if ($quote === null) {
                if ($char === "'" || $char === '"' || $char === '`') {
                    $quote = $char;
                } elseif ($char === ';' && $rejectTerminator) {
                    return false;
                }

                continue;
            }

            if ($char === '\\' && $backslashEscapes && $quote === "'") {
                $i++;

                continue;
            }

            if ($char === $quote) {
                if ($i + 1 < $length && $sql[$i + 1] === $quote) {
                    $i++;

                    continue;
                }

                $quote = null;
            }
        }

        return $quote === null;
    }

    private static function invalid(): never
    {
        throw new RuntimeException(__('backups.invalid_backup'));
    }

    private static function createStatement(string $table, string $driver): string
    {
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $row = (array) DB::connection()->selectOne('SHOW CREATE TABLE '.self::quoteName($table, $driver));

            return (string) ($row['Create Table'] ?? array_values($row)[1]);
        }

        if ($driver === 'sqlite') {
            return (string) DB::connection()->selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table])->sql;
        }

        throw new RuntimeException(__('backups.unsupported_driver', ['driver' => $driver]));
    }

    private static function indexStatements(string $table, string $driver): array
    {
        if ($driver !== 'sqlite') {
            return [];
        }

        return collect(DB::connection()->select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND sql IS NOT NULL", [$table]))
            ->pluck('sql')
            ->all();
    }

    private static function quoteName(string $name, string $driver): string
    {
        return in_array($driver, ['mysql', 'mariadb'], true) ? '`'.str_replace('`', '``', $name).'`' : '"'.str_replace('"', '""', $name).'"';
    }
}
