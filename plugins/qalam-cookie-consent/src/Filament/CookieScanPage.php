<?php

namespace QalamCookieConsent\Filament;

use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use QalamCookieConsent\Catalogue;
use QalamCookieConsent\Plugin;
use QalamCookieConsent\Scanner;
use QalamCookieConsent\Store;
use Throwable;
use UnitEnum;

class CookieScanPage extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'qalam-cookie-scan';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-finger-print';

    protected static ?int $navigationSort = 34;

    protected string $view = 'qalam-cookie-consent::scan';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.site');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-cookie-consent::messages.scan_title');
    }

    public function getTitle(): string
    {
        return __('qalam-cookie-consent::messages.scan_title');
    }

    public static function canAccess(): bool
    {
        return Plugin::canReport(auth()->user());
    }

    protected static function guard(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function mount(): void
    {
        static::guard();
    }

    /** @return array{result: ?array, rows: list<array>, trackers: list<array>, warnings: list<string>, unclassified: int} */
    public function report(): array
    {
        $stored = Store::get();
        $result = $stored['result'];
        $rows = Store::rows();
        $trackers = [];

        foreach ((array) ($result['trackers'] ?? []) as $tracker) {
            $key = (string) $tracker['key'];
            $trackers[$key] ??= ['provider' => $tracker['provider'], 'category' => $tracker['category'], 'gated' => 0, 'ungated' => 0, 'pages' => [], 'src' => $tracker['src']];
            $trackers[$key][$tracker['gated'] ? 'gated' : 'ungated']++;
            $trackers[$key]['pages'][$tracker['page']] = true;
        }

        $warnings = array_map(fn (array $w) => __('qalam-cookie-consent::messages.warn_'.$w['key'], self::params((array) ($w['params'] ?? []))), (array) ($result['warnings'] ?? []));
        $unclassified = count(array_filter($rows, fn (array $row) => $row['category'] === 'unclassified'));

        if ($unclassified > 0) {
            $warnings[] = __('qalam-cookie-consent::messages.warn_unclassified', ['count' => $unclassified]);
        }

        return [
            'result' => $result,
            'scanned_at' => is_string($result['scanned_at'] ?? null) ? qalam_admin_date($result['scanned_at']) : null,
            'rows' => $rows,
            'trackers' => array_values(array_map(fn (array $t) => $t + ['page_count' => count($t['pages'])], $trackers)),
            'warnings' => $warnings,
        ];
    }

    private static function params(array $params): array
    {
        foreach (['category', 'gated_as'] as $key) {
            if (isset($params[$key]) && in_array($params[$key], ['necessary', ...Plugin::CATEGORIES], true)) {
                $params[$key] = __('qalam-cookie-consent::messages.'.$params[$key]);
            }
        }

        return array_map(fn ($value) => is_scalar($value) ? (string) $value : '', $params);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('scan')->label(__('qalam-cookie-consent::messages.scan_now'))->icon('heroicon-o-magnifying-glass')->color('primary')
                ->action(function () {
                    static::guard();

                    try {
                        $result = Scanner::run();
                        Notification::make()->title(__('qalam-cookie-consent::messages.scan_done', ['pages' => count($result['pages']), 'cookies' => count($result['cookies']), 'trackers' => count(array_unique(array_column($result['trackers'], 'key')))]))->success()->send();
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->title(__('qalam-cookie-consent::messages.scan_failed'))->body($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }

    public function classifyAction(): Action
    {
        $t = fn (string $key) => __('qalam-cookie-consent::messages.'.$key);

        return Action::make('classify')->label($t('classify'))->icon('heroicon-o-pencil-square')->color('gray')->size('sm')
            ->modalHeading(fn (array $arguments) => $t('classify').': '.($arguments['name'] ?? ''))
            ->fillForm(function (array $arguments) {
                $name = (string) ($arguments['name'] ?? '');
                $entry = Store::get()['overrides'][$name] ?? Catalogue::cookie($name) ?? [];

                return [
                    'category' => $entry['category'] ?? null,
                    'provider' => $entry['provider'] ?? '',
                    'purpose_ar' => $entry['purpose']['ar'] ?? '',
                    'purpose_en' => $entry['purpose']['en'] ?? '',
                    'duration_ar' => $entry['duration']['ar'] ?? '',
                    'duration_en' => $entry['duration']['en'] ?? '',
                ];
            })
            ->schema([
                Select::make('category')->label($t('col_category'))->required()->native(false)
                    ->options(['necessary' => $t('necessary'), 'analytics' => $t('analytics'), 'marketing' => $t('marketing')]),
                TextInput::make('provider')->label($t('col_provider'))->maxLength(120),
                TextInput::make('purpose_ar')->label($t('purpose_ar'))->maxLength(500),
                TextInput::make('purpose_en')->label($t('purpose_en'))->maxLength(500)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('duration_ar')->label($t('duration_ar'))->maxLength(80),
                TextInput::make('duration_en')->label($t('duration_en'))->maxLength(80)->extraInputAttributes(['dir' => 'ltr']),
            ])
            ->action(function (array $arguments, array $data) use ($t) {
                static::guard();
                Store::override((string) ($arguments['name'] ?? ''), $data);
                Notification::make()->title($t('classified'))->success()->send();
            });
    }

    public function forgetAction(): Action
    {
        return Action::make('forget')->label(__('qalam-cookie-consent::messages.forget'))->icon('heroicon-o-arrow-uturn-left')->color('gray')->size('sm')->iconButton()
            ->tooltip(__('qalam-cookie-consent::messages.forget_help'))
            ->requiresConfirmation()
            ->action(function (array $arguments) {
                static::guard();
                Store::forget((string) ($arguments['name'] ?? ''));
            });
    }
}
