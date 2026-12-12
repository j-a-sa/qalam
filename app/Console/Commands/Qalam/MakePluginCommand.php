<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class MakePluginCommand extends QalamCommand
{
    protected $signature = 'qalam:make:plugin {slug : Lowercase letters, digits and dashes} {--name= : Display name} {--author= : Author name} {--force : Replace an existing folder}';

    protected $description = 'Create a new plugin with a manifest, hooks, a route, a migration, a settings page, translations and a test';

    protected function perform(): int
    {
        $slug = (string) $this->argument('slug');

        if (! preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 60) {
            throw new RuntimeException($this->t('make.invalid_slug'));
        }

        $target = base_path('plugins/'.$slug);

        if (File::exists($target)) {
            if (! $this->option('force')) {
                throw new RuntimeException($this->t('make.exists', ['path' => 'plugins/'.$slug]));
            }

            File::deleteDirectory($target);
        }

        $replace = [
            '{{ slug }}' => $slug,
            '{{ name }}' => str_replace(['"', '\\'], '', (string) ($this->option('name') ?: Str::headline($slug))),
            '{{ author }}' => str_replace(['"', '\\'], '', (string) ($this->option('author') ?: 'Me')),
            '{{ namespace }}' => Str::studly($slug),
            '{{ table }}' => Str::snake(Str::camel($slug)).'_visits',
            '{{ qalam }}' => preg_replace('/[^0-9.].*$/', '', (string) config('qalam.version')),
            '{{ today }}' => now()->toDateString(),
        ];

        $stubs = resource_path('stubs/plugin');
        $files = [];

        foreach (File::allFiles($stubs) as $stub) {
            $relative = str_replace('\\', '/', substr($stub->getRelativePathname(), 0, -5));

            if ($relative === 'database/migrations/create_table.php') {
                $relative = 'database/migrations/'.now()->format('Y_m_d_His').'_create_'.$replace['{{ table }}'].'_table.php';
            }

            if ($relative === 'tests/PluginTest.php') {
                $relative = 'tests/'.$replace['{{ namespace }}'].'Test.php';
            }

            File::ensureDirectoryExists(dirname($target.'/'.$relative));
            File::put($target.'/'.$relative, strtr(File::get($stub->getPathname()), $replace));
            $files[] = $relative;
        }

        sort($files);

        return $this->success($this->t('make.plugin_created', ['slug' => $slug, 'path' => 'plugins/'.$slug]), ['slug' => $slug, 'path' => 'plugins/'.$slug, 'files' => $files]);
    }
}
