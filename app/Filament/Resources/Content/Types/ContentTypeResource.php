<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Types;

use App\Content\Models\ContentType;
use App\Filament\Concerns\InAdminHub;
use App\Filament\Resources\Content\Types\Pages\CreateContentType;
use App\Filament\Resources\Content\Types\Pages\EditContentType;
use App\Filament\Resources\Content\Types\Pages\ListContentTypes;
use App\Models\Post;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

class ContentTypeResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = ContentType::class;

    protected static ?string $slug = 'content-types';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-plus';

    protected static ?int $navigationSort = 76;

    public const ICONS = [
        'heroicon-o-rectangle-stack', 'heroicon-o-briefcase', 'heroicon-o-building-office-2', 'heroicon-o-home-modern', 'heroicon-o-user-group',
        'heroicon-o-shopping-bag', 'heroicon-o-academic-cap', 'heroicon-o-calendar-days', 'heroicon-o-map-pin', 'heroicon-o-truck',
        'heroicon-o-wrench-screwdriver', 'heroicon-o-heart', 'heroicon-o-star', 'heroicon-o-photo', 'heroicon-o-document-text',
    ];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('fields.types');
    }

    public static function getModelLabel(): string
    {
        return __('fields.type');
    }

    public static function getPluralModelLabel(): string
    {
        return __('fields.types');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function canDelete($record): bool
    {
        return static::canViewAny() && ! Post::query()->withTrashed()->where('type', $record->slug)->exists();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('fields.'.$key);

        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label($t('singular'))->placeholder($t('singular_example'))->required()->maxLength(80),
                TextInput::make('plural')->label($t('plural'))->placeholder($t('plural_example'))->required()->maxLength(80),
                TextInput::make('slug')->label($t('slug'))->helperText($t('slug_help'))->required()->maxLength(30)
                    ->extraInputAttributes(['dir' => 'ltr'])
                    ->rule('regex:/^[a-z][a-z0-9-]{1,29}$/')
                    ->notIn(fn () => [...ContentType::RESERVED, ...\App\Content\Models\Taxonomy::query()->pluck('slug')->all()])
                    ->unique(ignoreRecord: true)
                    ->disabledOn('edit')
                    ->dehydrateStateUsing(fn (?string $state) => Str::lower(trim((string) $state))),
                Select::make('icon')->label($t('icon'))->native(false)->default(self::ICONS[0])
                    ->options(collect(self::ICONS)->mapWithKeys(fn ($i) => [$i => Str::of($i)->after('heroicon-o-')->replace('-', ' ')->title()->toString()])->all()),
                TextInput::make('description')->label($t('description'))->maxLength(500)->columnSpanFull(),
                CheckboxList::make('supports')->label(__('fields.supports.label'))->helperText(__('fields.supports.help'))
                    ->options(collect(ContentType::SUPPORTS)->mapWithKeys(fn (string $feature) => [$feature => __('fields.supports.'.$feature)])->all())
                    ->default(ContentType::DEFAULT_SUPPORTS)
                    ->columns(3)
                    ->columnSpanFull(),
                Toggle::make('has_archive')->label($t('has_archive'))->helperText($t('has_archive_help'))->default(true),
                TextInput::make('per_page')->label($t('per_page'))->numeric()->minValue(1)->maxValue(100)->default(12),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
                Toggle::make('is_active')->label($t('active'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('fields.'.$key);

        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('plural')->label($t('plural'))->icon(fn (ContentType $record) => $record->icon ?: self::ICONS[0])->searchable(),
                TextColumn::make('slug')->label($t('slug'))->formatStateUsing(fn (string $state) => '/'.$state.'/'),
                TextColumn::make('entries')->label($t('entries'))->state(fn (ContentType $record) => (int) (once(fn () => Post::query()->toBase()->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'))[$record->slug] ?? 0)),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContentTypes::route('/'),
            'create' => CreateContentType::route('/create'),
            'edit' => EditContentType::route('/{record}/edit'),
        ];
    }
}
