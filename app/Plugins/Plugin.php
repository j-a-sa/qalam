<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Core\Security\Secrets;
use App\Core\Settings\Settings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

abstract class Plugin
{
    public function __construct(public readonly PluginManifest $manifest) {}

    public function register(): void {}

    public function boot(): void {}

    public function activate(): void {}

    public function deactivate(): void {}

    public function uninstall(): void {}

    public function schedule(Schedule $schedule): void {}

    public function adminPages(): array
    {
        return [];
    }

    public function adminResources(): array
    {
        return [];
    }

    public function editorBlocks(): array
    {
        return [];
    }

    public function partials(): array
    {
        return [];
    }

    /**
     * Adds a site kit's example records (its "content" for this plugin), only when the plugin has none yet.
     *
     * @param  list<array>  $items
     * @return array{count?: int, link?: array{url: string, labels: array<string, string>}}
     */
    public function sampleContent(array $items): array
    {
        return [];
    }

    public function slug(): string
    {
        return $this->manifest->slug;
    }

    public function path(string $relative = ''): string
    {
        return rtrim($this->manifest->path.'/'.ltrim($relative, '/'), '/');
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        $stored = app(Settings::class)->get('plugin.'.$this->slug(), []);

        if (is_array($stored) && Arr::has($stored, $key)) {
            $value = Arr::get($stored, $key);

            // "password" fields are stored as "enc:<encrypted>"; older plain values pass through.
            if (Secrets::isEncrypted($value) && $this->settingType($key) === 'password') {
                $plain = Secrets::decrypt($value);

                if ($plain === null) {
                    // e.g. APP_KEY changed: the admin sees "enter it again" on the settings page.
                    Log::warning('Plugin setting cannot be decrypted; it must be entered again', ['plugin' => $this->slug(), 'key' => $key]);

                    return $default;
                }

                return $plain;
            }

            return $value;
        }

        foreach ($this->manifest->settingsSchema() as $field) {
            if (($field['key'] ?? null) === $key) {
                return $field['default'] ?? $default;
            }
        }

        return $default;
    }

    public function secret(string $key): ?string
    {
        $stored = app(Settings::class)->get('plugin.'.$this->slug(), []);
        $value = is_array($stored) ? Arr::get($stored, $key) : null;

        if (! is_string($value) || trim($value) === '') {
            return '';
        }

        $plain = Secrets::decrypt(trim($value));

        if ($plain === null) {
            Log::warning('Plugin secret cannot be decrypted; it must be entered again', ['plugin' => $this->slug(), 'key' => $key]);

            return null;
        }

        return trim($plain);
    }

    private function settingType(string $key): ?string
    {
        foreach ($this->manifest->settingsSchema() as $field) {
            if (($field['key'] ?? null) === $key) {
                return is_string($field['type'] ?? null) ? $field['type'] : null;
            }
        }

        return null;
    }

    public function trans(string $key, array $replace = []): string
    {
        return (string) __($this->slug().'::'.$key, $replace);
    }
}
