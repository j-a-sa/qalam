<?php

namespace Tests\Support;

use Illuminate\Support\Facades\File;

final class PluginFixture
{
    private static int $counter = 0;

    public static array $created = [];

    public static function make(string $body = '', array $manifest = [], array $files = []): string
    {
        self::$counter++;
        $slug = 'fixture-'.self::$counter.'-'.substr(md5(uniqid('', true)), 0, 6);
        $namespace = 'Fixture'.str_replace('-', '', ucwords(substr($slug, 8), '-')).'\\';
        $dir = base_path('plugins/'.$slug);

        File::ensureDirectoryExists($dir.'/src');

        File::put($dir.'/plugin.json', json_encode(array_merge([
            'name' => 'Fixture '.self::$counter,
            'slug' => $slug,
            'version' => '1.0.0',
            'class' => $namespace.'Plugin',
            'namespace' => $namespace,
        ], $manifest), JSON_PRETTY_PRINT));

        File::put($dir.'/src/Plugin.php', "<?php\n\nnamespace ".rtrim($namespace, '\\').";\n\nuse App\\Plugins\\Hooks;\n\nclass Plugin extends \\App\\Plugins\\Plugin\n{\n".$body."\n}\n");

        foreach ($files as $path => $contents) {
            File::ensureDirectoryExists(dirname($dir.'/'.$path));
            File::put($dir.'/'.$path, $contents);
        }

        self::$created[] = $dir;

        return $slug;
    }

    public static function cleanup(): void
    {
        foreach (self::$created as $dir) {
            File::deleteDirectory($dir);
        }

        self::$created = [];
    }

    public static function zip(string $directory, string $root, array $extra = []): string
    {
        $zipPath = sys_get_temp_dir().'/qalam-'.uniqid().'.zip';
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        if ($directory !== '') {
            foreach (File::allFiles($directory) as $file) {
                $zip->addFile($file->getPathname(), $root.'/'.str_replace('\\', '/', $file->getRelativePathname()));
            }
        }

        foreach ($extra as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();

        return $zipPath;
    }
}
