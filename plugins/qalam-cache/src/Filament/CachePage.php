<?php

namespace QalamCache\Filament;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Number;
use QalamCache\Cdn;
use QalamCache\Cloudflare;
use QalamCache\Config;
use QalamCache\DatabaseCleanup;
use QalamCache\Store;
use QalamCache\Warmer;
use UnitEnum;

class CachePage extends Page
{
    protected static ?string $slug = 'qalam-cache';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static ?int $navigationSort = 30;

    protected string $view = 'qalam-cache::page';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.site');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-cache::messages.title');
    }

    public function getTitle(): string
    {
        return __('qalam-cache::messages.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill(array_merge(Config::get(), ['cf_token' => '']));
    }

    public function stats(): array
    {
        $stats = Store::stats();

        return [
            'count' => Number::format($stats['count']),
            'fresh' => Number::format($stats['fresh']),
            'size' => Number::fileSize($stats['bytes'], 1),
            'queue' => Number::format(count(Warmer::queue())),
        ];
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key, array $r = []) => __('qalam-cache::messages.'.$key, $r);

        return [
            Action::make('warm')->label($t('warm'))->icon('heroicon-o-fire')->color('warning')
                ->action(function () use ($t) {
                    // Pages rendered inside this (logged-in) admin request are never stored in the
                    // page cache, so warming is left to the scheduler's anonymous requests.
                    $count = Warmer::enqueueAll();
                    Notification::make()->title($t('warm_started', ['count' => $count]))->body($t('warm_body'))->success()->send();
                }),
            Action::make('purgeUrl')->label($t('purge_url'))->icon('heroicon-o-link')->color('gray')
                ->schema([TextInput::make('url')->label($t('url'))->url()->required()->default(url('/'))->extraInputAttributes(['dir' => 'ltr'])])
                ->action(function (array $data) use ($t) {
                    $local = Store::purgeUrl($data['url']);
                    $remote = Cloudflare::fromConfig()?->purgeFiles([$data['url']]);
                    Notification::make()->title($local || $remote ? $t('url_purged') : $t('url_not_cached'))->success()->send();
                }),
            Action::make('cleanDatabase')->label($t('db_cleanup'))->icon('heroicon-o-circle-stack')->color('gray')
                ->requiresConfirmation()
                ->modalDescription(function () use ($t) {
                    $counts = DatabaseCleanup::counts();

                    return array_sum($counts) === 0 ? $t('db_cleanup_nothing') : $t('db_cleanup_help').' '.collect($counts)->filter()->map(fn ($n, $kind) => $t('db_'.$kind).': '.Number::format($n))->implode(' · ');
                })
                ->action(function () use ($t) {
                    $removed = array_sum(DatabaseCleanup::run());
                    Notification::make()->title($t('db_cleaned', ['count' => Number::format($removed)]))->success()->send();
                }),
            Action::make('purge')->label($t('purge_all'))->icon('heroicon-o-trash')->color('danger')
                ->requiresConfirmation()
                ->modalDescription(fn () => Cloudflare::fromConfig() ? $t('purge_all_cf') : $t('purge_all_help'))
                ->action(function () use ($t) {
                    Store::purgeAll();
                    $remote = Cloudflare::fromConfig()?->purgeEverything();

                    if (Config::get()['auto_warm']) {
                        Warmer::enqueueAll();
                    }

                    Notification::make()->title($t('purged'))->body($remote === false ? $t('cf_failed') : null)->success()->send();
                }),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-cache::messages.'.$key);

        return $schema
            ->statePath('data')
            ->components([
                Section::make($t('rules'))->columns(2)->schema([
                    Textarea::make('exclude')->label($t('exclude'))->helperText($t('exclude_help'))->rows(5)->maxLength(5000)->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull(),
                    Toggle::make('auto_warm')->label($t('auto_warm'))->helperText($t('auto_warm_help')),
                    TextInput::make('warm_per_minute')->label($t('warm_per_minute'))->numeric()->minValue(1)->maxValue(60)->required(),
                ]),
                Section::make($t('optimize'))->description($t('optimize_help'))->columns(3)->schema([
                    Toggle::make('minify_html')->label($t('minify_html')),
                    Toggle::make('minify_css')->label($t('minify_css')),
                    Toggle::make('defer_js')->label($t('defer_js'))->helperText($t('defer_js_help')),
                    Toggle::make('db_cleanup_weekly')->label($t('db_cleanup_weekly'))->helperText($t('db_cleanup_weekly_help'))->columnSpanFull(),
                ]),
                Section::make('Cloudflare')->description($t('cf_help'))->columns(2)->schema([
                    Toggle::make('cloudflare')->label($t('cf_enabled'))->live()->columnSpanFull(),
                    TextInput::make('cf_zone')->label($t('cf_zone'))->helperText($t('cf_zone_help'))->extraInputAttributes(['dir' => 'ltr'])
                        ->regex('/^[a-f0-9]{32}$/')->required(fn (Get $get) => (bool) $get('cloudflare'))->visible(fn (Get $get) => (bool) $get('cloudflare')),
                    TextInput::make('cf_token')->label($t('cf_token'))->helperText(fn () => Config::get()['cf_token'] !== '' ? $t('cf_token_saved') : $t('cf_token_help'))->password()->revealable()->maxLength(200)->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'off'])
                        ->required(fn (Get $get) => (bool) $get('cloudflare') && Config::get()['cf_token'] === '')->visible(fn (Get $get) => (bool) $get('cloudflare')),
                    Toggle::make('cf_on_change')->label($t('cf_on_change'))->visible(fn (Get $get) => (bool) $get('cloudflare'))->columnSpanFull(),
                ]),
                Section::make('CDN')->description($t('cdn_help'))->schema([
                    Toggle::make('cdn_enabled')->label($t('cdn_enabled'))->live(),
                    TextInput::make('cdn_url')->label($t('cdn_url'))->helperText($t('cdn_url_help'))->placeholder('https://cdn.example.com')->maxLength(255)->extraInputAttributes(['dir' => 'ltr'])
                        ->required(fn (Get $get) => (bool) $get('cdn_enabled'))->visible(fn (Get $get) => (bool) $get('cdn_enabled'))
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) use ($t) {
                            if (filled($value) && ! Cdn::validUrl(rtrim(trim((string) $value), '/'))) {
                                $fail($t('cdn_url_invalid'));
                            }
                        }),
                    CheckboxList::make('cdn_assets')->label($t('cdn_assets'))->options([
                        'uploads' => $t('cdn_uploads'),
                        'theme' => $t('cdn_theme'),
                        'static' => $t('cdn_static'),
                    ])->required(fn (Get $get) => (bool) $get('cdn_enabled'))->visible(fn (Get $get) => (bool) $get('cdn_enabled')),
                ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();

        if (trim((string) ($state['cf_token'] ?? '')) === '') {
            unset($state['cf_token']);
        }

        if (array_key_exists('cdn_url', $state)) {
            $state['cdn_url'] = rtrim(trim((string) $state['cdn_url']), '/');
        }

        Config::save($state);

        $this->data['cf_token'] = '';
        Notification::make()->title(__('qalam-cache::messages.saved'))->success()->send();
    }

    public function testCloudflare(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->save();
        $cloudflare = Cloudflare::fromConfig();
        $result = $cloudflare ? $cloudflare->verify() : ['ok' => false, 'message' => __('qalam-cache::messages.cf_missing')];

        Notification::make()
            ->title($result['ok'] ? __('qalam-cache::messages.cf_ok', ['zone' => $result['message']]) : __('qalam-cache::messages.cf_bad'))
            ->body($result['ok'] ? null : $result['message'])
            ->{$result['ok'] ? 'success' : 'danger'}()
            ->send();
    }

    public function testCdn(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->save();
        $result = Cdn::test();
        $t = fn (string $key, array $r = []) => __('qalam-cache::messages.'.$key, $r);

        Notification::make()
            ->title($result['ok'] ? $t('cdn_ok') : $t('cdn_bad'))
            ->body($result['url'] === null ? $t('cdn_missing') : $t('cdn_result', [
                'url' => $result['url'],
                'status' => $result['status'] ?? '-',
                'remote' => $result['remote'] === null ? '-' : Number::format($result['remote']),
                'local' => Number::format((int) $result['local']),
            ]))
            ->{$result['ok'] ? 'success' : 'danger'}()
            ->send();
    }
}
