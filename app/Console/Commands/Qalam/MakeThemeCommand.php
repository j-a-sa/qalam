<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Themes\ThemeManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class MakeThemeCommand extends QalamCommand
{
    private const BASE = 'qalam-default';

    protected $signature = 'qalam:make:theme {slug : Lowercase letters, digits and dashes} {--child-of= : Make a child theme of this theme} {--name= : Display name} {--author= : Author name} {--force : Replace an existing folder}';

    protected $description = 'Create a new theme, either a full copy of the default theme or a child theme';

    protected function perform(): int
    {
        $slug = (string) $this->argument('slug');
        $parent = (string) ($this->option('child-of') ?? '');

        if (! preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 60) {
            throw new RuntimeException($this->t('make.invalid_slug'));
        }

        $themes = app(ThemeManager::class);
        $source = $themes->find($parent !== '' ? $parent : self::BASE);

        if ($source === null) {
            throw new RuntimeException($this->t('theme.not_found', ['slug' => $parent !== '' ? $parent : self::BASE]));
        }

        $target = base_path('themes/'.$slug);

        if (File::exists($target)) {
            if (! $this->option('force')) {
                throw new RuntimeException($this->t('make.exists', ['path' => 'themes/'.$slug]));
            }

            File::deleteDirectory($target);
        }

        $manifest = json_decode(File::get($source->path.'/theme.json'), true) ?: [];
        $manifest = [
            'name' => (string) ($this->option('name') ?: Str::headline($slug)),
            'slug' => $slug,
            'version' => '0.1.0',
            'author' => (string) ($this->option('author') ?: 'Me'),
            'description' => $parent !== '' ? 'A child theme of '.$source->name().'.' : 'A theme based on '.$source->name().'.',
            'parent' => $parent !== '' ? $source->slug : null,
        ] + array_diff_key($manifest, array_flip(['name', 'slug', 'version', 'author', 'description', 'parent', 'credit_badge']));

        if ($parent !== '') {
            File::ensureDirectoryExists($target.'/templates');
            File::ensureDirectoryExists($target.'/assets');
            File::put($target.'/assets/style.css', '@import url("../'.$source->slug.'/style.css");'."\n");
            File::put($target.'/templates/single.twig', "{% extends '@parent/single.twig' %}\n\n{% block content %}\n<div class=\"".$slug."-single\">{{ parent() }}</div>\n{% endblock %}\n");
        } else {
            File::copyDirectory($source->path, $target);
            File::delete($target.'/CHANGELOG.md');
        }

        File::put($target.'/theme.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        File::put($target.'/CHANGELOG.md', "# Changelog\n\n## [0.1.0] - ".now()->toDateString()."\n\n### Added\n- First version.\n");
        $themes->refresh();

        return $this->success(
            $this->t($parent !== '' ? 'make.child_theme_created' : 'make.theme_created', ['slug' => $slug, 'parent' => $source->slug, 'path' => 'themes/'.$slug]),
            ['slug' => $slug, 'path' => 'themes/'.$slug, 'parent' => $parent !== '' ? $source->slug : null],
        );
    }
}
