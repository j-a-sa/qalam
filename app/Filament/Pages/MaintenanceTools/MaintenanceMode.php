<?php

declare(strict_types=1);

namespace App\Filament\Pages\MaintenanceTools;

use App\Core\Maintenance\MaintenanceMode as Maintenance;
use App\Core\Settings\Settings;
use App\Filament\Clusters\MaintenanceTools;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;
use Throwable;

class MaintenanceMode extends Page
{
    protected static ?string $cluster = MaintenanceTools::class;

    protected static ?string $slug = 'maintenance-mode';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-power';

    protected static ?int $navigationSort = 10;

    protected string $view = 'admin.maintenance-mode';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return MaintenanceTools::isSuperAdmin();
    }

    public static function getNavigationLabel(): string
    {
        return __('maintenance.navigation');
    }

    public function getTitle(): string
    {
        return __('maintenance.title');
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            return app(Maintenance::class)->isActive() ? '!' : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('rotate')
                ->label(__('maintenance.actions.rotate'))
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->requiresConfirmation()
                ->action(fn () => $this->rotateToken()),
            Action::make('view_site')
                ->label(__('maintenance.actions.view_site'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(url('/'), shouldOpenInNewTab: true),
        ];
    }

    public function mount(Maintenance $maintenance): void
    {
        $maintenance->ensureToken();
        $this->form->fill($this->stored($maintenance));
    }

    public function form(Schema $schema): Schema
    {
        $languages = collect(Maintenance::locales())->mapWithKeys(fn (string $code) => [$code => (string) config("qalam.locales.{$code}.name", strtoupper($code))]);
        $automatic = app(Maintenance::class)->isAutomatic() && app(Maintenance::class)->isActive();
        $off = app(Maintenance::class)->storedMode() === 'off';

        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('maintenance.sections.mode'))
                    ->description($automatic ? __('maintenance.auto_notice', ['reason' => $this->reasonLabel()]) : ($off ? __('maintenance.off_notice') : null))
                    ->schema([
                        Radio::make('mode')
                            ->label(__('maintenance.fields.mode'))
                            ->hiddenLabel()
                            ->options(collect(Maintenance::MODES)->mapWithKeys(fn ($m) => [$m => __("maintenance.fields.modes.{$m}")])->all())
                            ->required(),
                        DateTimePicker::make('launch_at')
                            ->label(__('maintenance.fields.launch_at'))
                            ->helperText(__('maintenance.fields.launch_at_help'))
                            ->seconds(false)
                            // Stored as wall-clock time in the site time zone (no conversion).
                            ->timezone((string) config('app.timezone')),
                        Toggle::make('auto_off')->label(__('maintenance.fields.auto_off')),
                        TextInput::make('retry_after')
                            ->label(__('maintenance.fields.retry_after'))
                            ->helperText(__('maintenance.fields.retry_after_help'))
                            ->numeric()->integer()->minValue(1)->maxValue(10080)->required(),
                    ]),

                Section::make(__('maintenance.sections.content'))
                    ->description(__('maintenance.sections.content_help'))
                    ->collapsible()
                    ->collapsed($off)
                    ->columns(min(2, max(1, $languages->count())))
                    ->schema([
                        ...$languages->map(fn (string $name, string $code) => TextInput::make("title.{$code}")
                            ->label(__('maintenance.fields.title', ['language' => $name]))
                            ->maxLength(160)
                            ->extraInputAttributes(['dir' => qalam_dir($code)]))->values()->all(),
                        ...$languages->map(fn (string $name, string $code) => Textarea::make("message.{$code}")
                            ->label(__('maintenance.fields.message', ['language' => $name]))
                            ->rows(3)->maxLength(2000)
                            ->extraInputAttributes(['dir' => qalam_dir($code)]))->values()->all(),
                        TextInput::make('contact')->label(__('maintenance.fields.contact'))->maxLength(190)->extraInputAttributes(['dir' => 'ltr']),
                    ]),

                Section::make(__('maintenance.sections.appearance'))
                    ->description(__('maintenance.sections.appearance_help'))
                    ->collapsible()
                    ->collapsed($off)
                    ->schema([
                        ColorPicker::make('background')
                            ->label(__('maintenance.fields.background'))
                            ->helperText(__('maintenance.fields.background_help'))
                            ->regex('/^#[0-9a-fA-F]{3,8}$/'),
                    ]),

                Section::make(__('maintenance.sections.access'))
                    ->description(__('maintenance.sections.access_help'))
                    ->collapsible()
                    ->collapsed($off)
                    ->schema([
                        TextInput::make('preview_url')
                            ->label(__('maintenance.fields.preview_url'))
                            ->helperText(__('maintenance.fields.preview_url_help'))
                            ->readOnly()->dehydrated(false)->copyable()
                            ->extraInputAttributes(['dir' => 'ltr']),
                        Textarea::make('allowed_ips')
                            ->label(__('maintenance.fields.allowed_ips'))
                            ->helperText(__('maintenance.fields.allowed_ips_help', ['ip' => (string) request()->ip()]))
                            ->rows(3)
                            ->extraInputAttributes(['dir' => 'ltr'])
                            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                                foreach (array_filter(array_map('trim', preg_split('/\r?\n|,/', (string) $value) ?: [])) as $entry) {
                                    [$ip, $bits] = array_pad(explode('/', $entry, 2), 2, null);

                                    if (! filter_var($ip, FILTER_VALIDATE_IP) || ($bits !== null && (! ctype_digit($bits) || (int) $bits > (str_contains($ip, ':') ? 128 : 32)))) {
                                        $fail(__('validation.ip', ['attribute' => __('maintenance.fields.allowed_ips')]).' ('.$entry.')');
                                    }
                                }
                            }),
                    ]),
            ]);
    }

    public function save(Settings $settings, Maintenance $maintenance): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $mode = in_array($state['mode'] ?? 'off', Maintenance::MODES, true) ? $state['mode'] : 'off';
        $locales = Maintenance::locales();
        $clean = fn ($values) => collect($locales)->mapWithKeys(fn ($code) => [$code => trim((string) (($values ?? [])[$code] ?? ''))])->filter()->all();

        $launch = null;

        if (filled($state['launch_at'] ?? null)) {
            try {
                $launch = Carbon::parse((string) $state['launch_at'])->format('Y-m-d H:i');
            } catch (Throwable) {
                $launch = null;
            }
        }

        $values = [
            'maintenance.mode' => $mode,
            // Keep other languages' texts that are not edited here (e.g. a language switched off for now).
            'maintenance.title' => array_replace((array) $maintenance->get('title', []), array_fill_keys($locales, null), $clean($state['title'] ?? [])),
            'maintenance.message' => array_replace((array) $maintenance->get('message', []), array_fill_keys($locales, null), $clean($state['message'] ?? [])),
            'maintenance.launch_at' => $launch,
            'maintenance.auto_off' => (bool) ($state['auto_off'] ?? true),
            'maintenance.retry_after' => max(1, (int) ($state['retry_after'] ?? 60)),
            'maintenance.background' => filled($state['background'] ?? null) ? (string) $state['background'] : null,
            'maintenance.contact' => trim((string) ($state['contact'] ?? '')),
            'maintenance.allowed_ips' => trim((string) ($state['allowed_ips'] ?? '')),
        ];

        // Saving while core switched maintenance on by itself keeps it automatic (so it still turns off
        // when the task ends) unless the admin picked a different mode, which then becomes theirs.
        if (! $maintenance->isAutomatic() || $mode !== $maintenance->storedMode()) {
            $values += ['maintenance.auto' => false, 'maintenance.auto_reason' => null, 'maintenance.auto_at' => null];
        }

        $values = array_map(fn ($v) => is_array($v) ? array_filter($v, fn ($t) => $t !== null) : $v, $values);
        $settings->setMany($values);

        Notification::make()->title(__('maintenance.saved'))->success()->send();
    }

    public function rotateToken(): void
    {
        abort_unless(static::canAccess(), 403);

        $maintenance = app(Maintenance::class);
        $maintenance->rotateToken();
        $this->data['preview_url'] = $maintenance->previewUrl();

        Notification::make()->title(__('maintenance.actions.rotated'))->success()->send();
    }

    private function stored(Maintenance $maintenance): array
    {
        $launch = $maintenance->launchAt();

        return [
            'mode' => $maintenance->storedMode(),
            'title' => (array) $maintenance->get('title', []),
            'message' => (array) $maintenance->get('message', []),
            'launch_at' => $launch?->format('Y-m-d H:i:s'),
            'auto_off' => (bool) $maintenance->get('auto_off', true),
            'retry_after' => (int) $maintenance->get('retry_after', 60),
            'background' => $maintenance->get('background'),
            'contact' => (string) $maintenance->get('contact', ''),
            'allowed_ips' => (string) $maintenance->get('allowed_ips', ''),
            'preview_url' => $maintenance->previewUrl(),
        ];
    }

    private function reasonLabel(): string
    {
        $reason = (string) app(Maintenance::class)->get('auto_reason', '');

        return __("maintenance.reasons.{$reason}") !== "maintenance.reasons.{$reason}" ? __("maintenance.reasons.{$reason}") : $reason;
    }
}
