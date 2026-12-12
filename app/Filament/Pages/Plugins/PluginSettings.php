<?php

declare(strict_types=1);

namespace App\Filament\Pages\Plugins;

use App\Core\Security\Secrets;
use App\Core\Settings\Settings;
use App\Filament\Support\AdminHubs;
use App\Plugins\PluginManager;
use App\Plugins\PluginManifest;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class PluginSettings extends Page
{
    protected static ?string $slug = 'plugins/settings';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'admin.plugin-settings';

    #[Url, Locked]
    public string $plugin = '';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('plugins.manage') ?? false;
    }

    public function mount(PluginManager $plugins, Settings $settings): void
    {
        abort_unless($plugins->isActive($this->plugin) && $this->manifest()?->settingsSchema(), 404);

        $stored = $settings->get('plugin.'.$this->plugin, []);
        $values = [];

        foreach ($this->manifest()->settingsSchema() as $field) {
            $key = (string) ($field['key'] ?? '');

            // Secrets never travel back to the browser: the field starts empty.
            if (($field['type'] ?? null) === 'password') {
                $values[$key] = null;

                continue;
            }

            $values[$key] = is_array($stored) && array_key_exists($key, $stored) ? $stored[$key] : ($field['default'] ?? null);
        }

        $this->form->fill($values);
    }

    public function getRenderHookScopes(): array
    {
        return [...parent::getRenderHookScopes(), AdminHubs::SETTINGS_SCOPE.$this->plugin];
    }

    public function getTitle(): string
    {
        return __('plugins.settings_for', ['name' => $this->manifest()?->name() ?? $this->plugin]);
    }

    public function form(Schema $schema): Schema
    {
        $sections = $this->manifest()?->settingsSections() ?? [];
        $fields = collect($this->manifest()?->settingsSchema() ?? [])
            ->filter(fn (array $field) => preg_match('/^[a-z][a-z0-9_]{0,63}$/', (string) ($field['key'] ?? '')))
            ->groupBy(fn (array $field) => is_string($field['section'] ?? null) && isset($sections[$field['section']]) ? $field['section'] : '');
        $components = $fields->get('', collect())->map(fn (array $field) => $this->component($field))->values()->all();

        foreach ($sections as $id => $section) {
            if (! $fields->has($id)) {
                continue;
            }

            $components[] = Section::make($this->localized($section['label'] ?? $id))
                ->description(empty($section['help']) ? null : $this->localized($section['help']))
                ->schema($fields->get($id)->map(fn (array $field) => $this->component($field))->values()->all());
        }

        return $schema->statePath('data')->components($components);
    }

    public function save(Settings $settings): void
    {
        abort_unless(static::canAccess(), 403);

        if (\App\Demo\DemoGuard::locksSettings(auth()->user(), $this->plugin)) {
            Notification::make()->title(__('admin.demo.blocked'))->warning()->send();

            return;
        }

        $state = $this->form->getState();
        $stored = $this->stored();

        foreach ($this->manifest()?->settingsSchema() ?? [] as $field) {
            $key = (string) ($field['key'] ?? '');

            if (($field['type'] ?? null) !== 'password' || ! array_key_exists($key, $state)) {
                continue;
            }

            // Blank keeps the saved secret (a legacy plaintext one gets encrypted now); anything typed
            // is stored encrypted.
            $state[$key] = blank($state[$key])
                ? Secrets::encryptOnce($stored[$key] ?? null)
                : Secrets::encrypt((string) $state[$key]);
        }

        $settings->set('plugin.'.$this->plugin, $state);

        Notification::make()->title(__('settings.saved'))->success()->send();
    }

    /** 'none', 'saved', or 'unreadable' (an enc: value the current app key cannot decrypt). */
    private function secretState(string $key): string
    {
        $value = $this->stored()[$key] ?? null;

        if (blank($value)) {
            return 'none';
        }

        if (Secrets::isEncrypted($value) && Secrets::decrypt($value) === null) {
            Log::warning('Plugin setting cannot be decrypted; it must be entered again', ['plugin' => $this->plugin, 'key' => $key]);

            return 'unreadable';
        }

        return 'saved';
    }

    private function stored(): array
    {
        $stored = app(Settings::class)->get('plugin.'.$this->plugin, []);

        return is_array($stored) ? $stored : [];
    }

    private function manifest(): ?PluginManifest
    {
        return app(PluginManager::class)->manifest($this->plugin);
    }

    private function component(array $field)
    {
        $key = $field['key'];
        $label = $this->localized($field['label'] ?? $key);

        $component = match ($field['type'] ?? 'text') {
            'textarea' => Textarea::make($key)->rows(4)->maxLength(5000),
            'toggle' => Toggle::make($key),
            'select' => Select::make($key)->options(collect($field['options'] ?? [])->map(fn ($o) => $this->localized($o))->all())->native(false),
            'number' => TextInput::make($key)->numeric(),
            'color' => ColorPicker::make($key),
            'email' => TextInput::make($key)->email(),
            'url' => TextInput::make($key)->url(),
            'password' => TextInput::make($key)->password()->maxLength(500)->autocomplete('new-password')->extraInputAttributes(['dir' => 'ltr']),
            default => TextInput::make($key)->maxLength(500),
        };

        $component->label($label);

        if (in_array($field['type'] ?? 'text', ['text', 'url', 'email', 'textarea'], true) && (($field['dir'] ?? null) === 'ltr' || in_array($field['type'] ?? 'text', ['url', 'email'], true))) {
            $component->extraInputAttributes(['dir' => 'ltr']);
        }

        $isPassword = ($field['type'] ?? null) === 'password';
        $secret = $isPassword ? $this->secretState($key) : 'none';
        // An undecryptable secret is as good as none: it must be entered again.
        $hasSecret = $secret === 'saved';
        $help = ! empty($field['help']) ? $this->localized($field['help']) : null;

        if ($isPassword) {
            $status = match ($secret) {
                'saved' => __('plugins.password_saved'),
                'unreadable' => __('plugins.password_unreadable'),
                default => '',
            };

            // Never echo the secret (nor {value}) into the page.
            $help = trim($status.' '.str_replace('{value}', '', (string) $help)) ?: null;
        }

        if ($help !== null) {
            $component->helperText(str_contains($help, '{')
                ? fn (Get $get) => str_replace(['{site_url}', '{value}'], [rtrim(url('/'), '/'), (string) $get($key)], $help)
                : $help);
        }

        // A saved secret already satisfies "required": leaving the field blank keeps it.
        if (! empty($field['required']) && ! $hasSecret) {
            $component->required();
        }

        return $component;
    }

    private function localized(mixed $value): string
    {
        return is_array($value) ? (string) ($value[app()->getLocale()] ?? $value['en'] ?? reset($value)) : (string) $value;
    }
}
