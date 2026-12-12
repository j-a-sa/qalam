<?php

$root = dirname(__DIR__);
$options = getopt('', ['version::', 'skip-composer', 'keep-staging']);

$configFile = (string) file_get_contents($root.'/config/qalam.php');
preg_match("/'version'\s*=>\s*'([^']+)'/", $configFile, $match);
$version = $options['version'] ?? ($match[1] ?? '0.0.0');

if (! preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?$/', $version)) {
    fail("Invalid version: {$version}");
}

$dist = $root.'/build/dist';
$staging = $dist.'/qalam';
$zipFile = $dist.'/qalam-'.$version.'.zip';

/** Kept in the repository for tests and developers, but not sent to customer sites. */
const NOT_SHIPPED = ['hello-qalam'];

$exclude = [
    '.git', '.github', '.idea', '.vscode', '.claude', 'node_modules', 'tests', 'build', 'vendor', 'docker', '.dockerignore',
    '.env', '.env.backup', '.env.testing', '.phpunit.cache', '.phpunit.result.cache', 'phpunit.xml', '.editorconfig', '.gitattributes',
    'public/themes', 'public/hot', 'storage/framework/page-cache', 'storage/framework/twig',
];

$emptyDirs = [
    'storage/app/public', 'storage/app/qalam', 'storage/framework/cache/data', 'storage/framework/sessions',
    'storage/framework/views', 'storage/framework/testing', 'storage/logs', 'bootstrap/cache', 'public/uploads', 'plugins', 'themes',
];

step("Building Qalam {$version}");

if (! is_file($root.'/public/qalam-admin/manifest.json')) {
    fwrite(STDERR, "The admin theme is not compiled. Run `npm ci && npm run build` in the Qalam folder first.\n");
    exit(1);
}

removeDir($staging);
@unlink($zipFile);
mkdir($staging, 0755, true);

step('Copying source');
copyTree($root, $staging, $root, $exclude);

step('Keeping bundled plugins and themes only');
foreach (['plugins', 'themes'] as $folder) {
    foreach (glob($staging.'/'.$folder.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
        if (! in_array(basename($dir), bundled($root, $folder), true) || in_array(basename($dir), NOT_SHIPPED, true)) {
            removeDir($dir);
            echo '  left out '.$folder.'/'.basename($dir).PHP_EOL;
        }
    }
}

foreach ($emptyDirs as $dir) {
    if (! is_dir($staging.'/'.$dir)) {
        mkdir($staging.'/'.$dir, 0755, true);
    }
}

foreach (['storage', 'bootstrap/cache'] as $dir) {
    cleanRuntime($staging.'/'.$dir);
}

cleanUploads($staging.'/public/uploads');

foreach (glob($staging.'/database/*.sqlite') ?: [] as $file) {
    unlink($file);
}

file_put_contents($staging.'/config/qalam.php', preg_replace("/'version'\s*=>\s*'[^']+'/", "'version' => '{$version}'", (string) file_get_contents($staging.'/config/qalam.php')));

if (! isset($options['skip-composer'])) {
    step('Installing production dependencies');
    run('composer install --no-dev --optimize-autoloader --classmap-authoritative --no-interaction --no-progress --no-scripts', $staging);
    run(escapeshellarg(PHP_BINARY).' artisan package:discover --ansi', $staging);
    @unlink($staging.'/.env');
}

if (isset($options['skip-composer']) && ! is_dir($staging.'/vendor') && is_dir($root.'/vendor')) {
    step('Copying existing vendor/');
    mkdir($staging.'/vendor', 0755, true);
    copyTree($root.'/vendor', $staging.'/vendor', $root.'/vendor', []);
}

if (! is_dir($staging.'/vendor')) {
    fail('vendor/ is missing. Run without --skip-composer.');
}

if (is_dir($staging.'/vendor/mpdf/mpdf/ttfonts')) {
    step('Removing unused mPDF fonts');
    removeDir($staging.'/vendor/mpdf/mpdf/ttfonts');
}

if (! is_dir($staging.'/public/js/filament')) {
    fail('Filament assets are missing in public/. Run "php artisan filament:assets" before building.');
}

step('Writing manifest');
$files = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($staging, FilesystemIterator::SKIP_DOTS));

foreach ($iterator as $file) {
    if (! $file->isFile()) {
        continue;
    }

    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($staging) + 1));

    if ($relative === '.qalam-manifest.json' || preservedPath($relative)) {
        continue;
    }

    $files[$relative] = hash_file('sha256', $file->getPathname());
}

ksort($files);
file_put_contents($staging.'/.qalam-manifest.json', json_encode(['version' => $version, 'built_at' => gmdate('c'), 'files' => $files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

step('Creating ZIP');
$zip = new ZipArchive;
$zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($staging, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);

foreach ($iterator as $file) {
    $relative = 'qalam/'.str_replace('\\', '/', substr($file->getPathname(), strlen($staging) + 1));
    $file->isDir() ? $zip->addEmptyDir($relative) : $zip->addFile($file->getPathname(), $relative);
}

$zip->close();

if (! isset($options['keep-staging'])) {
    removeDir($staging);
}

$sha = hash_file('sha256', $zipFile);
file_put_contents($zipFile.'.sha256', $sha.'  '.basename($zipFile)."\n");

step('Done');
echo "  File:    {$zipFile}\n";
echo '  Size:    '.number_format(filesize($zipFile) / 1048576, 1)." MB\n";
echo "  SHA-256: {$sha}\n";

function preservedPath(string $path): bool
{
    foreach (['.env', 'storage/', 'bootstrap/cache/', 'public/uploads/', 'public/themes/', 'database/database.sqlite'] as $prefix) {
        if ($path === rtrim($prefix, '/') || str_starts_with($path, $prefix)) {
            return true;
        }
    }

    return false;
}

function copyTree(string $source, string $target, string $root, array $exclude): void
{
    foreach (scandir($source) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $source.'/'.$item;
        $relative = str_replace('\\', '/', substr($path, strlen($root) + 1));

        if (in_array($relative, $exclude, true) || is_link($path)) {
            continue;
        }

        if (is_dir($path)) {
            @mkdir($target.'/'.$item, 0755, true);
            copyTree($path, $target.'/'.$item, $root, $exclude);
        } else {
            copy($path, $target.'/'.$item);
        }
    }
}

function cleanRuntime(string $dir): void
{
    if (! is_dir($dir)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getFilename() !== '.gitignore') {
            unlink($file->getPathname());
        }
    }
}

function cleanUploads(string $dir): void
{
    foreach (glob($dir.'/*') ?: [] as $item) {
        is_dir($item) ? removeDir($item) : unlink($item);
    }
}

function removeDir(string $dir): void
{
    if (! is_dir($dir)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

    foreach ($iterator as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }

    rmdir($dir);
}

function run(string $command, string $cwd): void
{
    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $cwd);
    $exit = is_resource($process) ? proc_close($process) : 1;

    if ($exit !== 0) {
        fail("Command failed: {$command}");
    }
}

function step(string $message): void
{
    echo "› {$message}\n";
}

function fail(string $message): never
{
    fwrite(STDERR, "✗ {$message}\n");
    exit(1);
}

function bundled(string $root, string $folder): array
{
    $tracked = [];
    exec('git -C '.escapeshellarg($root).' ls-files '.escapeshellarg($folder).' 2>'.(DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null'), $lines, $code);

    if ($code === 0) {
        foreach ($lines as $line) {
            $parts = explode('/', str_replace('\\', '/', $line));

            if (count($parts) > 2) {
                $tracked[$parts[1]] = true;
            }
        }
    }

    return $tracked !== [] ? array_keys($tracked) : ($folder === 'plugins' ? ['hello-qalam'] : ['qalam-default']);
}
