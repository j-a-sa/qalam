<?php

declare(strict_types=1);

namespace App\Plugins;

use Illuminate\Support\Facades\File;

final class HookScanner
{
    private const FIRES = ['doAction' => 'action', 'applyFilters' => 'filter', 'applyTypedFilters' => 'filter'];

    public function core(): array
    {
        return $this->scan(app_path(), 'core');
    }

    public function plugins(): array
    {
        $found = [];
        $plugins = app(PluginManager::class);

        foreach ($plugins->manifests() as $slug => $manifest) {
            $found = [...$found, ...$this->scan($plugins->directory().'/'.$slug, 'plugin:'.$slug)];
        }

        return $found;
    }

    public function scan(string $directory, string $source): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $found = [];

        foreach (File::allFiles($directory) as $file) {
            if ($file->getExtension() !== 'php' || str_contains(str_replace('\\', '/', $file->getPathname()), '/tests/') || str_contains(str_replace('\\', '/', $file->getPathname()), '/vendor/')) {
                continue;
            }

            foreach ($this->scanCode((string) file_get_contents($file->getPathname())) as $hook) {
                $found[] = $hook + ['source' => $source, 'file' => $this->relative($file->getPathname())];
            }
        }

        usort($found, fn (array $a, array $b) => [$a['hook'], $a['file'], $a['line']] <=> [$b['hook'], $b['file'], $b['line']]);

        return $found;
    }

    public function scanCode(string $code): array
    {
        $tokens = array_values(array_filter(token_get_all($code), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        $found = [];

        foreach ($tokens as $i => $token) {
            if (! is_array($token) || ! in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED], true) || ! str_ends_with($token[1], 'Hooks')) {
                continue;
            }

            $colon = $tokens[$i + 1] ?? null;
            $method = $tokens[$i + 2] ?? null;

            if (! is_array($colon) || $colon[0] !== T_DOUBLE_COLON || ! is_array($method) || ! isset(self::FIRES[$method[1]]) || ($tokens[$i + 3] ?? null) !== '(') {
                continue;
            }

            $arguments = $this->arguments($tokens, $i + 4);
            $typed = $method[1] === 'applyTypedFilters';
            $name = $this->name($arguments[$typed ? 1 : 0] ?? []);

            if ($name === null) {
                continue;
            }

            $found[] = [
                'hook' => $name,
                'type' => self::FIRES[$method[1]],
                'returns' => $typed ? $this->literal($arguments[0] ?? []) : null,
                'arguments' => array_map(fn (array $arg) => $this->source($arg), array_slice($arguments, $typed ? 2 : 1)),
                'line' => $method[2],
            ];
        }

        return $found;
    }

    private function arguments(array $tokens, int $start): array
    {
        $arguments = [];
        $current = [];
        $depth = 0;

        for ($i = $start, $count = count($tokens); $i < $count; $i++) {
            $token = $tokens[$i];
            $text = is_array($token) ? $token[1] : $token;

            if (in_array($text, ['(', '[', '{'], true) || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif (in_array($text, [')', ']', '}'], true)) {
                if ($depth === 0) {
                    if ($current !== []) {
                        $arguments[] = $current;
                    }

                    break;
                }

                $depth--;
            } elseif ($text === ',' && $depth === 0) {
                $arguments[] = $current;
                $current = [];

                continue;
            }

            $current[] = $token;
        }

        return $arguments;
    }

    private function name(array $argument): ?string
    {
        $first = $argument[0] ?? null;

        if (! is_array($first) || $first[0] !== T_CONSTANT_ENCAPSED_STRING) {
            return null;
        }

        $name = substr($first[1], 1, -1);

        return count($argument) > 1 ? $name.'*' : $name;
    }

    private function literal(array $argument): ?string
    {
        $text = $this->source($argument);

        return $text === '' ? null : trim(str_replace(['::class', "'", '"', '.'], '', $text));
    }

    private function source(array $argument): string
    {
        return trim(implode(' ', array_map(fn ($t) => is_array($t) ? $t[1] : $t, $argument)));
    }

    private function relative(string $path): string
    {
        $base = str_replace('\\', '/', base_path()).'/';
        $path = str_replace('\\', '/', $path);

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }
}
