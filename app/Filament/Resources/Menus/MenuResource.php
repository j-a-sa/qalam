<?php

declare(strict_types=1);

namespace App\Filament\Resources\Menus;

use App\Filament\Resources\Concerns\HookedComponents;
use App\Filament\Resources\Menus\Pages\CreateMenu;
use App\Filament\Resources\Menus\Pages\EditMenu;
use App\Filament\Resources\Menus\Pages\ListMenus;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Models\Tag;
use App\Plugins\Hooks;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class MenuResource extends Resource
{
    protected static ?string $model = Menu::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bars-3';

    protected static ?int $navigationSort = 10;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.appearance');
    }

    public static function getModelLabel(): string
    {
        return __('content.menus.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('content.menus.plural');
    }

    public static function itemSchema(): array
    {
        return [
            Select::make('type')
                ->label(__('content.menus.item_type'))
                ->options(collect(MenuItem::TYPES)->mapWithKeys(fn (string $t) => [$t => __('content.menus.types.'.$t)])->all())
                ->default('custom')
                ->required()
                ->live()
                ->native(false),
            Select::make('target_id')
                ->label(__('content.menus.target'))
                ->options(fn (Get $get) => static::targetOptions((string) $get('type')))
                ->searchable()
                ->required(fn (Get $get) => $get('type') !== 'custom')
                ->visible(fn (Get $get) => $get('type') !== 'custom'),
            TextInput::make('url')
                ->label(__('content.menus.url'))
                ->maxLength(2048)
                ->rule('regex:/^(https?:\/\/|\/|#|mailto:|tel:)/i')
                ->required(fn (Get $get) => $get('type') === 'custom')
                ->visible(fn (Get $get) => $get('type') === 'custom')
                ->extraInputAttributes(['dir' => 'ltr']),
            TextInput::make('label')
                ->label(__('content.menus.label'))
                ->maxLength(255)
                ->required(fn (Get $get) => $get('type') === 'custom'),
            Toggle::make('open_new_tab')->label(__('content.menus.new_tab')),
        ];
    }

    public static function targetOptions(string $type): array
    {
        return match ($type) {
            'post' => Post::query()->where('type', Post::TYPE_POST)->latest('id')->limit(200)->pluck('title', 'id')->all(),
            'page' => Post::query()->where('type', Post::TYPE_PAGE)->orderBy('title')->limit(200)->pluck('title', 'id')->all(),
            'category' => Category::query()->orderBy('name')->pluck('name', 'id')->all(),
            'tag' => Tag::query()->orderBy('name')->pluck('name', 'id')->all(),
            default => [],
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(HookedComponents::schema(Hooks::applyTypedFilters('array', 'admin.menus.form', [
            Section::make()->columns(3)->schema([
                TextInput::make('name')->label(__('content.fields.name'))->required()->maxLength(120),
                Select::make('location')
                    ->label(__('content.menus.location'))
                    ->options(collect(Menu::LOCATIONS)->mapWithKeys(fn (string $l) => [$l => __('content.menus.locations.'.$l)])->all())
                    ->placeholder(__('content.menus.no_location'))
                    ->native(false)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('locale', $get('locale'))),
                Select::make('locale')
                    ->label(__('content.fields.locale'))
                    ->options(collect(config('qalam.locales'))->map(fn (array $l) => $l['name'])->all())
                    ->default(fn () => qalam_setting('general.default_locale', config('app.locale')))
                    ->required()
                    ->live()
                    ->native(false),
            ]),
            Repeater::make('rootItems')
                ->label(__('content.menus.items'))
                ->relationship()
                ->orderColumn('sort')
                ->collapsible()
                ->itemLabel(fn (array $state) => $state['label'] ?? null)
                ->columns(2)
                ->schema([
                    ...static::itemSchema(),
                    Repeater::make('children')
                        ->label(__('content.menus.children'))
                        ->relationship()
                        ->orderColumn('sort')
                        ->collapsible()
                        ->collapsed()
                        ->itemLabel(fn (array $state) => $state['label'] ?? null)
                        ->columns(2)
                        ->schema(static::itemSchema())
                        ->columnSpanFull(),
                ])
                ->columnSpanFull(),
        ], $schema)));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => Hooks::applyTypedFilters(Builder::class, 'admin.menus.query', $query))
            ->columns(HookedComponents::columns(Hooks::applyTypedFilters('array', 'admin.menus.columns', [
                TextColumn::make('name')->label(__('content.fields.name'))->searchable(),
                TextColumn::make('location')
                    ->label(__('content.menus.location'))
                    ->formatStateUsing(fn (?string $state) => $state ? __('content.menus.locations.'.$state) : '—'),
                TextColumn::make('locale')
                    ->label(__('content.fields.locale'))
                    ->formatStateUsing(fn (string $state) => config("qalam.locales.{$state}.name", $state)),
                TextColumn::make('items_count')->counts('items')->label(__('content.menus.items')),
            ], $table)))
            ->filters(HookedComponents::filters(Hooks::applyTypedFilters('array', 'admin.menus.filters', [], $table)))
            ->recordActions(HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.menus.actions', [EditAction::make(), DeleteAction::make()], $table)))
            ->toolbarActions(HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.menus.bulk_actions', [], $table)));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMenus::route('/'),
            'create' => CreateMenu::route('/create'),
            'edit' => EditMenu::route('/{record}/edit'),
        ];
    }
}
