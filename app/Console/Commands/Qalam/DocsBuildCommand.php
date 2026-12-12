<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Plugins\HookCatalog;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

class DocsBuildCommand extends QalamCommand
{
    private const GLOBAL_OPTIONS = ['help', 'silent', 'quiet', 'verbose', 'version', 'ansi', 'no-ansi', 'no-interaction', 'env', 'json', 'lang'];

    private const GLOBAL_ARGUMENTS = ['command'];

    protected $signature = 'qalam:docs:build {--check : Only report generated files that are out of date}';

    protected $description = 'Generate the hooks and command-line references in docs/';

    protected function perform(): int
    {
        $files = [];

        foreach (['en', 'ar'] as $locale) {
            $files['docs/'.$locale.'/hooks.md'] = $this->hooks($locale);
            $files['docs/'.$locale.'/cli.md'] = $this->cli($locale);
        }

        $stale = [];

        foreach ($files as $path => $content) {
            $full = base_path($path);

            if (! is_file($full) || File::get($full) !== $content) {
                $stale[] = $path;

                if (! $this->option('check')) {
                    File::ensureDirectoryExists(dirname($full));
                    File::put($full, $content);
                }
            }
        }

        if ($this->option('check')) {
            return $stale === []
                ? $this->success($this->t('docs.current'), ['stale' => []])
                : $this->failure($this->t('docs.stale', ['files' => implode(', ', $stale)]), ['stale' => $stale]);
        }

        return $this->success($this->t('docs.built', ['count' => count($stale)]), ['written' => $stale, 'files' => array_keys($files)]);
    }

    private function hooks(string $locale): string
    {
        $text = fn (string $key, array $replace = []) => __('cli.docs.'.$key, $replace, $locale);
        $entries = HookCatalog::all();
        ksort($entries);
        $groups = [];

        foreach ($entries as $entry) {
            $groups[explode('.', $entry['name'])[0]][] = $entry;
        }

        $out = $this->frontMatter($text('hooks_title'), $text('hooks_description'), $locale, 'hooks', 60);
        $out .= '# '.$text('hooks_title')."\n\n".$text('hooks_intro')."\n\n";
        $out .= "```php\nuse App\\Plugins\\Hooks;\n\nHooks::action('post.published', fn (\$post) => logger(\$post->title));\nHooks::filter('post.content', fn (string \$html, \$post) => \$html, priority: 20);\n```\n\n";
        $out .= $text('hooks_closed')."\n\n";

        foreach ($groups as $group => $items) {
            $out .= '## `'.$group."`\n\n";

            foreach ($items as $entry) {
                $out .= '### `'.$entry['name']."`\n\n";
                $out .= '- '.$text('type').': '.$text($entry['type'])."\n";
                $out .= '- '.$text('since').': '.$entry['since']."\n";

                if ($entry['value']) {
                    $out .= '- '.$text('value').': `'.$entry['value']."`\n";
                }

                if ($entry['args'] !== []) {
                    $out .= '- '.$text('arguments').': '.implode(', ', array_map(fn ($a) => '`'.$a.'`', $entry['args']))."\n";
                }

                $out .= "\n".$entry[$locale]."\n\n```php\n".HookCatalog::example($entry)."\n```\n\n";
            }
        }

        return rtrim($out)."\n";
    }

    private function cli(string $locale): string
    {
        $text = fn (string $key, array $replace = []) => __('cli.docs.'.$key, $replace, $locale);
        $commands = array_filter(Artisan::all(), fn ($command, $name) => str_starts_with($name, 'qalam:'), ARRAY_FILTER_USE_BOTH);
        ksort($commands);

        $out = $this->frontMatter($text('cli_title'), $text('cli_description'), $locale, 'cli', 70);
        $out .= '# '.$text('cli_title')."\n\n".$text('cli_intro')."\n\n";

        foreach ($commands as $name => $command) {
            $key = 'cli.commands.'.$name;
            $definition = $command->getDefinition();
            $out .= '## `'.$name."`\n\n";
            $out .= (Lang::has($key, $locale, false) ? __($key, [], $locale) : $command->getDescription())."\n\n";
            $out .= $command instanceof QalamCommand ? '' : $text('plain_command')."\n\n";
            $arguments = array_filter($definition->getArguments(), fn (InputArgument $argument) => ! in_array($argument->getName(), self::GLOBAL_ARGUMENTS, true));
            $out .= "```\nphp artisan ".$this->synopsis($name, $arguments, $definition->getOptions())."\n```\n\n";

            $rows = [];

            foreach ($arguments as $argument) {
                $rows[] = '| `'.$argument->getName().'` | '.($argument->isRequired() ? $text('required') : $text('optional')).' | '.$argument->getDescription().' |';
            }

            foreach ($definition->getOptions() as $option) {
                if (in_array($option->getName(), self::GLOBAL_OPTIONS, true)) {
                    continue;
                }

                $rows[] = '| `--'.$option->getName().($option->acceptValue() ? '=' : '').'` | '.$text('option').' | '.$option->getDescription().' |';
            }

            if ($rows !== []) {
                $out .= '| '.$text('name').' | '.$text('kind').' | '.$text('details')." |\n|---|---|---|\n".implode("\n", $rows)."\n\n";
            }
        }

        return rtrim($out)."\n";
    }

    private function synopsis(string $name, array $arguments, array $options): string
    {
        $parts = [$name];

        foreach ($arguments as $argument) {
            $parts[] = $argument instanceof InputArgument && $argument->isRequired() ? '<'.$argument->getName().'>' : '['.$argument->getName().']';
        }

        foreach ($options as $option) {
            if ($option instanceof InputOption && ! in_array($option->getName(), self::GLOBAL_OPTIONS, true)) {
                $parts[] = '[--'.$option->getName().($option->acceptValue() ? '=' : '').']';
            }
        }

        return implode(' ', $parts);
    }

    private function frontMatter(string $title, string $description, string $locale, string $slug, int $order): string
    {
        return "---\ntitle: \"".$title."\"\ndescription: \"".$description."\"\nlang: ".$locale."\ndir: ".($locale === 'ar' ? 'rtl' : 'ltr')."\nslug: ".$slug."\norder: ".$order."\ngenerated: true\n---\n\n";
    }
}
