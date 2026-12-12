<?php

declare(strict_types=1);

namespace App\Filament\Pages\MaintenanceTools;

use App\Core\Translation\Overrides;
use App\Filament\Clusters\MaintenanceTools;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** System → Maintenance & Tools → Interface texts: search any text of Qalam or a plugin and replace it. */
class Translations extends Page
{
    protected static ?string $cluster = MaintenanceTools::class;

    protected static ?string $slug = 'translations';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-language';

    protected static ?int $navigationSort = 25;

    protected string $view = 'admin.maintenance-tools.translations';

    public string $locale = '';

    public string $search = '';

    public bool $changedOnly = false;

    /** @var array<string, string> md5 of the key => new text (keys hold dots, which Livewire reads as nesting) */
    public array $edits = [];

    public static function canAccess(): bool
    {
        return MaintenanceTools::isSuperAdmin();
    }

    public static function getNavigationLabel(): string
    {
        return __('tools.translations.title');
    }

    public function getTitle(): string
    {
        return __('tools.translations.title');
    }

    public function mount(): void
    {
        $this->locale = array_key_exists(app()->getLocale(), self::locales()) ? app()->getLocale() : (string) array_key_first(self::locales());
    }

    public static function locales(): array
    {
        return collect(array_keys((array) config('qalam.locales')))->mapWithKeys(fn ($code) => [(string) $code => (string) (config('qalam.locales.'.$code.'.name') ?? $code)])->all();
    }

    public function getViewData(): array
    {
        $locale = array_key_exists($this->locale, self::locales()) ? $this->locale : (string) array_key_first(self::locales());
        $overrides = (array) (Overrides::all()[$locale] ?? []);
        $needle = mb_strtolower(trim($this->search));
        $rows = [];

        if ($needle !== '' || $this->changedOnly) {
            foreach (Overrides::catalog($locale) as $key => $text) {
                if ($this->changedOnly && ! isset($overrides[$key])) {
                    continue;
                }

                if ($needle !== '' && ! str_contains(mb_strtolower($key), $needle) && ! str_contains(mb_strtolower($text), $needle) && ! str_contains(mb_strtolower((string) ($overrides[$key] ?? '')), $needle)) {
                    continue;
                }

                $rows[] = ['key' => $key, 'text' => $text, 'override' => $overrides[$key] ?? null];

                if (count($rows) >= 50) {
                    break;
                }
            }
        }

        foreach ($rows as $row) {
            $this->edits[md5($row['key'])] ??= (string) ($row['override'] ?? '');
        }

        return ['rows' => $rows, 'locales' => self::locales(), 'count' => count($overrides)];
    }

    public function save(string $key): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(Overrides::validLocale($this->locale), 422);
        abort_unless(array_key_exists($key, Overrides::catalog($this->locale)), 404);

        Overrides::set($this->locale, $key, (string) ($this->edits[md5($key)] ?? ''));
        Notification::make()->success()->title(__('tools.translations.saved'))->send();
    }

    public function restore(string $key): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(Overrides::validLocale($this->locale), 422);

        Overrides::set($this->locale, $key, null);
        $this->edits[md5($key)] = '';
        Notification::make()->success()->title(__('tools.translations.restored'))->send();
    }

    public function updatedLocale(): void
    {
        $this->edits = [];
    }
}
