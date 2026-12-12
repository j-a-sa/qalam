<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Plugins\HookCatalog;
use App\Plugins\HookRegistry;
use App\Plugins\HookScanner;

class HooksListCommand extends QalamCommand
{
    protected $signature = 'qalam:hooks:list {--source= : core, plugins, or a plugin slug} {--search= : Only hooks whose name contains this text}';

    protected $description = 'List every hook with its arguments, where it is fired and how many listeners it has';

    protected function perform(): int
    {
        $data = $this->hooks();
        $rows = array_map(fn (array $h) => [
            $h['name'],
            $this->t('hooks.'.$h['type']),
            implode(', ', array_filter([$h['value'], ...$h['args']])),
            $h['since'] ?? '-',
            implode(', ', $h['sources']),
            $h['listeners'],
        ], $data);

        return $this->listing(
            [$this->t('columns.hook'), $this->t('columns.type'), $this->t('columns.arguments'), $this->t('columns.since'), $this->t('columns.source'), $this->t('columns.listeners')],
            $rows,
            $data,
        );
    }

    private function hooks(): array
    {
        $scanner = app(HookScanner::class);
        $source = (string) ($this->option('source') ?? '');
        $search = (string) ($this->option('search') ?? '');
        $registered = app(HookRegistry::class)->registered();
        $found = match (true) {
            $source === 'core' => $scanner->core(),
            $source === 'plugins' => $scanner->plugins(),
            $source !== '' => array_values(array_filter($scanner->plugins(), fn (array $h) => $h['source'] === 'plugin:'.$source)),
            default => [...$scanner->core(), ...$scanner->plugins()],
        };

        $hooks = [];

        foreach ($found as $hook) {
            $entry = HookCatalog::find($hook['hook']);
            $key = $entry['name'] ?? $hook['hook'];

            if ($search !== '' && ! str_contains($key, $search)) {
                continue;
            }

            $hooks[$key] ??= [
                'name' => $key,
                'type' => $hook['type'],
                'value' => $entry['value'] ?? ($hook['type'] === 'filter' ? ($hook['returns'] ?? 'mixed').' $value' : null),
                'args' => $entry['args'] ?? array_slice($hook['arguments'], $hook['type'] === 'filter' ? 1 : 0),
                'since' => $entry['since'] ?? null,
                'description' => $entry[$this->language()] ?? null,
                'sources' => [],
                'locations' => [],
                'listeners' => ($registered['actions'][$hook['hook']] ?? 0) + ($registered['filters'][$hook['hook']] ?? 0),
            ];
            $hooks[$key]['sources'] = array_values(array_unique([...$hooks[$key]['sources'], $hook['source']]));
            $hooks[$key]['locations'][] = $hook['file'].':'.$hook['line'];
        }

        ksort($hooks);

        return array_values($hooks);
    }
}
