<?php

$app = '/var/www/qalam';
$enabled = strtolower((string) getenv('QALAM_OPCACHE_PRELOAD'));

if (! in_array($enabled, ['1', 'on', 'true', 'yes'], true) || ! is_file($app.'/vendor/autoload.php')) {
    return;
}

$folders = [
    'vendor/laravel/framework/src/Illuminate/Collections',
    'vendor/laravel/framework/src/Illuminate/Container',
    'vendor/laravel/framework/src/Illuminate/Contracts',
    'vendor/laravel/framework/src/Illuminate/Database',
    'vendor/laravel/framework/src/Illuminate/Events',
    'vendor/laravel/framework/src/Illuminate/Http',
    'vendor/laravel/framework/src/Illuminate/Pipeline',
    'vendor/laravel/framework/src/Illuminate/Routing',
    'vendor/laravel/framework/src/Illuminate/Support',
    'vendor/laravel/framework/src/Illuminate/View',
    'vendor/symfony/http-foundation',
    'vendor/symfony/http-kernel',
    'vendor/symfony/routing',
    'vendor/twig/twig/src',
];

foreach ($folders as $folder) {
    if (! is_dir($app.'/'.$folder)) {
        continue;
    }

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app.'/'.$folder, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        $path = $file->getPathname();

        if (str_ends_with($path, '.php') && ! str_contains($path, '/Tests/') && ! str_contains($path, '/Testing/') && ! str_contains($path, '/stubs/')) {
            @opcache_compile_file($path);
        }
    }
}
