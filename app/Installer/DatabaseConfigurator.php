<?php

declare(strict_types=1);

namespace App\Installer;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;

class DatabaseConfigurator
{
    public function test(array $data): ?string
    {
        try {
            $pdo = $this->connect($data);
            $pdo->query('SELECT 1');

            if ($data['driver'] === 'mysql') {
                $version = (string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);

                if (! $this->supportedMysqlVersion($version)) {
                    return __('installer.database.version_unsupported', ['version' => $version]);
                }
            }
        } catch (PDOException $e) {
            return $e->getMessage();
        }

        return null;
    }

    public function apply(array $data): void
    {
        $connection = $data['driver'];

        $settings = $connection === 'sqlite'
            ? ['database' => $data['database']]
            : [
                'host' => $data['host'],
                'port' => $data['port'],
                'database' => $data['database'],
                'username' => $data['username'],
                'password' => $data['password'],
            ];

        foreach ($settings as $key => $value) {
            config(["database.connections.{$connection}.{$key}" => $value]);
        }

        config(['database.default' => $connection]);
        DB::purge($connection);
        DB::setDefaultConnection($connection);
    }

    public function envValues(array $data): array
    {
        if ($data['driver'] === 'sqlite') {
            return [
                'DB_CONNECTION' => 'sqlite',
                'DB_DATABASE' => $data['database'],
            ];
        }

        return [
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $data['host'],
            'DB_PORT' => $data['port'],
            'DB_DATABASE' => $data['database'],
            'DB_USERNAME' => $data['username'],
            'DB_PASSWORD' => $data['password'],
        ];
    }

    public function migrate(): void
    {
        Artisan::call('migrate', ['--force' => true]);
        Artisan::call('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);
    }

    private function connect(array $data): PDO
    {
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5];

        if ($data['driver'] === 'sqlite') {
            if (! is_file($data['database'])) {
                touch($data['database']);
            }

            return new PDO('sqlite:'.$data['database'], null, null, $options);
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $data['host'], (int) $data['port'], $data['database']);

        return new PDO($dsn, $data['username'], $data['password'], $options);
    }

    private function supportedMysqlVersion(string $version): bool
    {
        if (stripos($version, 'mariadb') !== false) {
            preg_match('/(\d+\.\d+\.\d+)-MariaDB/i', $version, $m);

            return version_compare($m[1] ?? $version, '10.3.0', '>=');
        }

        return version_compare($version, '5.7.0', '>=');
    }
}
