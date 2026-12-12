<?php

declare(strict_types=1);

namespace App\Filament\Pages\Api;

use App\Api\ApiSettings as Options;
use App\Core\Settings\Settings;
use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

class ApiSettings extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'api';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-code-bracket-square';

    protected static ?int $navigationSort = 76;

    protected string $view = 'admin.api.settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can('settings.manage') && ! $user->isDemoAdmin();
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('api.admin.settings.title');
    }

    public function getTitle(): string
    {
        return __('api.admin.settings.title');
    }

    public function getSubheading(): ?string
    {
        return __('api.admin.settings.lead');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('docs')
                ->label(__('api.admin.settings.docs'))
                ->icon('heroicon-o-book-open')
                ->color('gray')
                ->url(url('/api/docs'), shouldOpenInNewTab: true),
        ];
    }

    public function mount(): void
    {
        $this->form->fill([
            'enabled' => Options::enabled(),
            'headless' => Options::headless(),
            'frontend_url' => (string) Options::get('api.frontend_url'),
            'cors_origins' => implode("\n", Options::corsOrigins()),
            'rate_token' => Options::tokenLimit(),
            'rate_ip' => Options::ipLimit(),
            'preview_minutes' => Options::previewMinutes(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('api.admin.settings.access'))->schema([
                    Toggle::make('enabled')->label(__('api.admin.settings.enabled'))->helperText(__('api.admin.settings.enabled_help')),
                    Textarea::make('cors_origins')
                        ->label(__('api.admin.settings.cors'))
                        ->helperText(__('api.admin.settings.cors_help'))
                        ->rows(3)
                        ->maxLength(4000)
                        ->extraInputAttributes(['dir' => 'ltr']),
                ]),
                Section::make(__('api.admin.settings.limits'))->columns(3)->schema([
                    TextInput::make('rate_token')->label(__('api.admin.settings.rate_token'))->numeric()->integer()->minValue(1)->maxValue(10000)->required(),
                    TextInput::make('rate_ip')->label(__('api.admin.settings.rate_ip'))->numeric()->integer()->minValue(1)->maxValue(10000)->required(),
                    TextInput::make('preview_minutes')->label(__('api.admin.settings.preview_minutes'))->numeric()->integer()->minValue(5)->maxValue(10080)->required(),
                ]),
                Section::make(__('api.admin.settings.headless'))->description(__('api.admin.settings.headless_help'))->schema([
                    Toggle::make('headless')->label(__('api.admin.settings.headless_on')),
                    TextInput::make('frontend_url')
                        ->label(__('api.admin.settings.frontend_url'))
                        ->helperText(__('api.admin.settings.frontend_url_help'))
                        ->url()
                        ->maxLength(255)
                        ->extraInputAttributes(['dir' => 'ltr']),
                ]),
            ]);
    }

    public function save(Settings $settings): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $origins = preg_split('/[\s,]+/', (string) ($state['cors_origins'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $clean = array_values(array_unique(array_filter(array_map(fn (string $origin) => $origin === '*' ? '*' : Options::origin($origin), $origins))));

        $settings->setMany([
            'api.enabled' => (bool) ($state['enabled'] ?? true),
            'api.headless' => (bool) ($state['headless'] ?? false),
            'api.frontend_url' => trim((string) ($state['frontend_url'] ?? '')),
            'api.cors_origins' => implode("\n", $clean),
            'api.rate_token' => (int) $state['rate_token'],
            'api.rate_ip' => (int) $state['rate_ip'],
            'api.preview_minutes' => (int) $state['preview_minutes'],
        ]);

        $this->form->fill([...$state, 'cors_origins' => implode("\n", $clean)]);
        Notification::make()->title(__('api.admin.saved'))->success()->send();
    }
}
