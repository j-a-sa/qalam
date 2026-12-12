<?php

namespace QalamSeo\Filament\Resources\Redirects;

use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamSeo\Filament\Resources\Redirects\Pages\CreateRedirect;
use QalamSeo\Filament\Resources\Redirects\Pages\EditRedirect;
use QalamSeo\Filament\Resources\Redirects\Pages\ListRedirects;
use QalamSeo\Models\Redirect;
use UnitEnum;

class RedirectResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = Redirect::class;

    protected static ?string $slug = 'qalam-seo/redirects';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-right';

    protected static ?int $navigationSort = 80;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.site');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-seo::messages.redirects');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-seo::messages.redirect');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-seo::messages.redirects');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function statuses(): array
    {
        return [
            301 => __('qalam-seo::messages.status_301'),
            302 => __('qalam-seo::messages.status_302'),
            410 => __('qalam-seo::messages.status_410'),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-seo::messages.'.$key);

        return $schema->components([
            Toggle::make('is_regex')->label($t('regex'))->helperText($t('regex_help'))->live()->default(false),
            TextInput::make('from_path')->label($t('from'))->helperText(fn (Get $get) => $get('is_regex') ? $t('from_regex_help') : $t('from_help'))->required()->maxLength(500)->extraInputAttributes(['dir' => 'ltr'])
                // Paths are stored normalized (/Old-Page/ -> /old-page), so check duplicates the same way;
                // a plain unique() rule compares the raw input and lets the database reject the save.
                ->rules([fn (?Redirect $record, Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record, $get) {
                    if ($get('is_regex')) {
                        if (! Redirect::validPattern(trim((string) $value))) {
                            $fail(__('qalam-seo::messages.bad_regex'));
                        }

                        return;
                    }

                    $path = Redirect::normalize((string) $value);

                    if (Redirect::query()->where('from_path', $path)->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))->exists()) {
                        $fail(__('qalam-seo::messages.duplicate', ['path' => $path]));
                    }
                }])
                ->dehydrateStateUsing(fn ($state, Get $get) => $get('is_regex') ? trim((string) $state) : Redirect::normalize((string) $state)),
            Select::make('status')->label($t('type'))->options(self::statuses())->default(301)->required()->live()->native(false),
            TextInput::make('to_url')->label($t('to'))->helperText(fn (Get $get) => $get('is_regex') ? $t('to_regex_help') : $t('to_help'))->maxLength(1000)->extraInputAttributes(['dir' => 'ltr'])
                ->required(fn (Get $get) => (int) $get('status') !== 410)
                ->rules([fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                    if (! $get('is_regex') && (int) $get('status') !== 410 && Redirect::loops((string) $get('from_path'), (string) $value)) {
                        $fail(__('qalam-seo::messages.loop'));
                    }
                }])
                ->visible(fn (Get $get) => (int) $get('status') !== 410),
            Toggle::make('is_active')->label($t('active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-seo::messages.'.$key);

        return $table
            ->columns([
                TextColumn::make('from_path')->label($t('from'))->searchable()->fontFamily('mono')->limit(50),
                TextColumn::make('to_url')->label($t('to'))->searchable()->fontFamily('mono')->limit(50)->placeholder('—'),
                TextColumn::make('status')->label($t('type'))->badge(),
                IconColumn::make('is_regex')->label($t('regex'))->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('hits')->label($t('hits'))->numeric()->sortable(),
                TextColumn::make('last_hit_at')->label($t('last_hit'))->since()->placeholder('—'),
                IconColumn::make('is_active')->label($t('active'))->boolean(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRedirects::route('/'),
            'create' => CreateRedirect::route('/create'),
            'edit' => EditRedirect::route('/{record}/edit'),
        ];
    }
}
