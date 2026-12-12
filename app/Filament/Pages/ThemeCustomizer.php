<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Core\Settings\Settings;
use App\Themes\ThemeManager;
use BackedEnum;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\URL;
use UnitEnum;

class ThemeCustomizer extends Page
{
    protected static ?string $slug = 'appearance/theme';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-swatch';

    protected static ?int $navigationSort = 5;

    protected string $view = 'admin.theme-customizer';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.appearance');
    }

    public static function getNavigationLabel(): string
    {
        return __('themes.title');
    }

    public function getTitle(): string
    {
        return __('themes.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('themes.manage') ?? false;
    }

    public function mount(ThemeManager $themes): void
    {
        $this->fillFor($themes->active()->slug);
    }

    public function fillFor(string $slug): void
    {
        $themes = app(ThemeManager::class);
        $theme = $themes->find($slug) ?? $themes->active();
        $tokens = $themes->tokens($theme);

        $this->form->fill([
            'theme' => $theme->slug,
            'colors' => array_intersect_key($tokens['colors'] ?? [], array_flip($theme->customizer()['colors'] ?? [])),
            'fonts' => array_intersect_key($tokens['fonts'] ?? [], array_flip($theme->customizer()['fonts'] ?? [])),
            'options' => array_intersect_key($tokens['options'] ?? [], $theme->customizerOptions()),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $themes = app(ThemeManager::class);

        return $schema
            ->statePath('data')
            ->components([
                Select::make('theme')
                    ->label(__('themes.active'))
                    ->options(collect($themes->all())->map(fn ($t) => $t->name().' ('.$t->version().')')->all())
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (?string $state) => $state ? $this->fillFor($state) : null)
                    ->native(false),
                Section::make(__('themes.colors'))
                    ->columns(3)
                    ->schema(fn (Get $get) => collect(($themes->find((string) $get('theme')) ?? $themes->active())->customizer()['colors'] ?? [])
                        ->map(fn (string $key) => ColorPicker::make('colors.'.$key)
                            ->label(__('themes.color_names.'.$key))
                            ->regex('/^#[0-9a-fA-F]{3,8}$/')
                            ->extraInputAttributes(['dir' => 'ltr'])
                            ->live(debounce: 600))
                        ->all()),
                Section::make(__('themes.fonts'))
                    ->columns(2)
                    ->schema(fn (Get $get) => collect(($themes->find((string) $get('theme')) ?? $themes->active())->customizer()['fonts'] ?? [])
                        ->map(fn (string $key) => Select::make('fonts.'.$key)
                            ->label(__('themes.font_names.'.$key))
                            ->options(array_combine(array_keys(ThemeManager::FONTS), array_keys(ThemeManager::FONTS)))
                            ->live()
                            ->native(false))
                        ->all()),
                Section::make(__('themes.options'))
                    ->columns(2)
                    ->visible(fn (Get $get) => ($themes->find((string) $get('theme')) ?? $themes->active())->customizerOptions() !== [])
                    ->schema(fn (Get $get) => collect(($themes->find((string) $get('theme')) ?? $themes->active())->customizerOptions())
                        ->map(fn (array $option, string $key) => $option['type'] === 'toggle'
                            ? Toggle::make('options.'.$key)->label(self::localized($option['label'], $key))->live()
                            : Select::make('options.'.$key)
                                ->label(self::localized($option['label'], $key))
                                ->options(collect($option['choices'])->map(fn ($label, $value) => self::localized($label, (string) $value))->all())
                                ->selectablePlaceholder(false)
                                ->live()
                                ->native(false))
                        ->values()
                        ->all()),
            ]);
    }

    /** A theme.json label: a string, or {"ar": "…", "en": "…"}. Falls back to the key. */
    private static function localized(mixed $label, string $fallback): string
    {
        if (is_array($label)) {
            $label = $label[app()->getLocale()] ?? $label['en'] ?? reset($label);
        }

        return is_string($label) && $label !== '' ? $label : str($fallback)->replace('_', ' ')->ucfirst()->toString();
    }

    public function previewUrl(): string
    {
        $payload = base64_encode((string) json_encode([
            'theme' => $this->data['theme'] ?? null,
            'custom' => ['colors' => $this->data['colors'] ?? [], 'fonts' => $this->data['fonts'] ?? [], 'options' => $this->data['options'] ?? []],
        ]));

        return URL::temporarySignedRoute('qalam.preview', now()->addMinutes(30), ['d' => $payload]);
    }

    public function save(ThemeManager $themes, Settings $settings): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $theme = $themes->find($state['theme']) ?? abort(422);

        if (! $theme->hasIndexTemplate()) {
            Notification::make()->title(__('plugins.errors.theme_index'))->danger()->send();

            return;
        }

        $settings->set('theme.'.$theme->slug, [
            'colors' => $state['colors'] ?? [],
            'fonts' => $state['fonts'] ?? [],
            'options' => $state['options'] ?? [],
        ]);

        $themes->activate($theme->slug);

        Notification::make()->title(__('themes.saved'))->success()->send();
    }

    public function resetToDefaults(ThemeManager $themes, Settings $settings): void
    {
        abort_unless(static::canAccess(), 403);

        $settings->set('theme.'.($this->data['theme'] ?? ''), []);
        $this->fillFor((string) ($this->data['theme'] ?? ''));

        Notification::make()->title(__('themes.reset_done'))->success()->send();
    }
}
