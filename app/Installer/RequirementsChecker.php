<?php

declare(strict_types=1);

namespace App\Installer;

class RequirementsChecker
{
    public function check(): array
    {
        $config = config('qalam.requirements');
        $items = [];

        $items[] = [
            'group' => 'php',
            'label' => 'PHP >= '.$config['php'],
            'current' => PHP_VERSION,
            'ok' => version_compare(PHP_VERSION, $config['php'], '>='),
        ];

        foreach ($config['extensions'] as $extension) {
            $items[] = [
                'group' => 'extensions',
                'label' => $extension,
                'current' => null,
                'ok' => extension_loaded($extension),
            ];
        }

        $image = array_values(array_filter($config['image_extensions'], 'extension_loaded'));

        $items[] = [
            'group' => 'extensions',
            'label' => implode(' / ', $config['image_extensions']),
            'current' => $image[0] ?? null,
            'ok' => $image !== [],
        ];

        foreach ($config['writable'] as $dir) {
            $path = base_path($dir);

            if (! is_dir($path)) {
                @mkdir($path, 0755, true);
            }

            $items[] = [
                'group' => 'writable',
                'label' => $dir,
                'current' => null,
                'ok' => is_dir($path) && is_writable($path),
            ];
        }

        $items[] = [
            'group' => 'writable',
            'label' => '.env',
            'current' => null,
            'ok' => is_writable(config('qalam.env_path')) || (! is_file(config('qalam.env_path')) && is_writable(dirname(config('qalam.env_path')))),
        ];

        return $items;
    }

    public function passes(): bool
    {
        return collect($this->check())->every(fn (array $item) => $item['ok']);
    }
}
