<?php

declare(strict_types=1);

namespace App\Installer;

final class EnvironmentBootstrapper
{
    public static function ensureEnvFile(string $basePath): void
    {
        $env = $basePath.'/.env';
        $example = $basePath.'/.env.example';

        if (is_file($env) || ! is_file($example) || ! is_writable($basePath)) {
            return;
        }

        $contents = (string) file_get_contents($example);
        $key = 'base64:'.base64_encode(random_bytes(32));
        $contents = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$key, $contents, 1);

        file_put_contents($env, $contents, LOCK_EX);
        @chmod($env, 0640);
    }
}
