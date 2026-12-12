<?php

declare(strict_types=1);

namespace App\Filament\Pages\Content;

use App\Core\Settings\Settings;
use App\Filament\Concerns\InAdminHub;
use App\Models\Post;
use App\Search\Engines\DatabaseEngine;
use App\Search\Reindexer;
use App\Search\SearchEngines;
use App\Search\Vocabulary;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Laravel\Scout\EngineManager;
use UnitEnum;

class SearchSettings extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'search-settings';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-magnifying-glass';

    protected static ?int $navigationSort = 79;

    protected string $view = 'admin.content.search';

    public ?array $data = [];

    public bool $rebuilding = false;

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
        return __('search.title');
    }

    public function getTitle(): string
    {
        return __('search.title');
    }

    public function getSubheading(): ?string
    {
        return __('search.lead');
    }

    public function mount(): void
    {
        $this->form->fill([
            'engine' => SearchEngines::configured(),
            'meilisearch_host' => SearchEngines::meilisearchHost(),
            'meilisearch_key' => '',
        ]);

        $this->rebuilding = Reindexer::running();
    }

    public function form(Schema $schema): Schema
    {
        $fixed = SearchEngines::meilisearchFromEnvironment();
        $meilisearch = fn (Get $get) => in_array($get('engine'), [SearchEngines::AUTO, SearchEngines::MEILISEARCH], true);

        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('search.engine'))->schema([
                    Select::make('engine')
                        ->label(__('search.engine'))
                        ->helperText(filled(config('qalam.search.engine')) ? __('search.from_environment') : __('search.engine_help'))
                        ->options(collect([SearchEngines::AUTO, ...SearchEngines::ENGINES])->mapWithKeys(fn (string $e) => [$e => SearchEngines::label($e)])->all())
                        ->disableOptionWhen(fn (string $value) => $value === SearchEngines::TNTSEARCH && ! SearchEngines::tntAvailable())
                        ->disabled(filled(config('qalam.search.engine')))
                        ->native(false)
                        ->live()
                        ->required(),
                    TextInput::make('meilisearch_host')
                        ->label(__('search.meilisearch_host'))
                        ->helperText($fixed ? __('search.from_environment') : __('search.meilisearch_host_help'))
                        ->url()
                        ->maxLength(255)
                        ->disabled($fixed)
                        ->extraInputAttributes(['dir' => 'ltr'])
                        ->visible($meilisearch),
                    TextInput::make('meilisearch_key')
                        ->label(__('search.meilisearch_key'))
                        ->helperText(filled(qalam_setting('search.meilisearch_key')) ? __('search.key_kept') : null)
                        ->password()
                        ->revealable()
                        ->maxLength(255)
                        ->disabled($fixed)
                        ->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'off'])
                        ->visible($meilisearch),
                ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $values = [];

        if (! filled(config('qalam.search.engine'))) {
            $values['search.engine'] = (string) ($state['engine'] ?? SearchEngines::AUTO);
        }

        if (! SearchEngines::meilisearchFromEnvironment()) {
            $values['search.meilisearch_host'] = rtrim(trim((string) ($state['meilisearch_host'] ?? '')), '/');

            if (filled($state['meilisearch_key'] ?? null)) {
                $values['search.meilisearch_key'] = Crypt::encryptString((string) $state['meilisearch_key']);
            } elseif ($values['search.meilisearch_host'] === '') {
                $values['search.meilisearch_key'] = null;
            }
        }

        app(Settings::class)->setMany($values);
        $this->form->fill(['meilisearch_key' => ''] + $state);

        if (SearchEngines::active() === SearchEngines::MEILISEARCH
            && ! app(EngineManager::class)->forgetDrivers()->engine(SearchEngines::MEILISEARCH)->healthy()) {
            Notification::make()->title(__('search.meilisearch_unreachable'))->warning()->send();

            return;
        }

        Notification::make()->title(__('search.saved'))->body(Reindexer::needed() ? __('search.saved_rebuild') : null)->success()->send();
    }

    public function rebuild(): void
    {
        abort_unless(static::canAccess(), 403);

        if (! Reindexer::running()) {
            Reindexer::start();
        }

        $this->rebuilding = true;
        $this->continueRebuild();
    }

    public function continueRebuild(): void
    {
        abort_unless(static::canAccess(), 403);

        if (Reindexer::step(Reindexer::BATCH, 8) === null) {
            $this->rebuilding = false;
            Notification::make()->title(__('search.rebuilt'))->success()->send();
        }
    }

    public function cancelRebuild(): void
    {
        abort_unless(static::canAccess(), 403);

        Reindexer::cancel();
        $this->rebuilding = false;
    }

    /** @return array<string, mixed> */
    public function status(): array
    {
        $engine = SearchEngines::active();
        $state = Reindexer::state();

        return [
            'engine' => SearchEngines::label($engine),
            'ready' => Reindexer::ready($engine),
            'fulltext' => (new DatabaseEngine)->usesFullText(),
            'documents' => Post::query()->published()->count(),
            'words' => DB::table(Vocabulary::TABLE)->count(),
            'progress' => $state === null ? null : [
                'done' => (int) $state['done'],
                'total' => max(1, (int) $state['total']),
                'percent' => min(100, (int) floor(100 * (int) $state['done'] / max(1, (int) $state['total']))),
            ],
        ];
    }
}
