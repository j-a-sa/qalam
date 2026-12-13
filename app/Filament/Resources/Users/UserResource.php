<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users;

use App\Demo\DemoGuard;
use App\Filament\Resources\Concerns\HookedComponents;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Plugins\Hooks;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 80;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getModelLabel(): string
    {
        return __('admin.users.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.users.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(HookedComponents::schema(Hooks::applyTypedFilters('array', 'admin.users.form', [
            TextInput::make('name')
                ->label(__('admin.users.name'))
                ->required()
                ->maxLength(120),
            TextInput::make('slug')
                ->label(__('admin.users.slug'))
                ->helperText(fn () => new \Illuminate\Support\HtmlString(str_replace('@@path@@', '<bdi dir="ltr">/'.e(\App\Content\Permalinks::base('author')).'/'.e(__('admin.users.slug_segment')).'</bdi>', e(__('admin.users.slug_help', ['path' => '@@path@@'])))))
                ->maxLength(120)
                ->extraInputAttributes(['dir' => 'ltr']),
            \Filament\Forms\Components\Textarea::make('bio')
                ->label(__('admin.users.bio'))
                ->rows(3)
                ->maxLength(1000)
                ->columnSpanFull(),
            TextInput::make('email')
                ->label(__('admin.users.email'))
                ->email()
                ->required()
                ->maxLength(190)
                ->unique(ignoreRecord: true)
                ->extraInputAttributes(['dir' => 'ltr']),
            CheckboxList::make('roles')
                ->label(__('admin.users.role'))
                ->relationship('roles', 'name', modifyQueryUsing: fn (Builder $query) => DemoGuard::scopeAssignableRoles($query, auth()->user()))
                ->getOptionLabelFromRecordUsing(fn (Role $record) => \App\Core\Users\Roles::label($record->name))
                // Enforced again on save, so a forged payload cannot grant or drop the admin role in demo mode.
                ->saveRelationshipsUsing(function (CheckboxList $component, ?User $record, $state) {
                    $before = $record?->roles()->pluck('name')->all() ?? [];
                    $component->state(DemoGuard::guardRoles(auth()->user(), $record, (array) $state));
                    $component->saveStateToRelationship();

                    if ($record) {
                        \App\Core\Users\Roles::announceChange($record, $before);
                    }
                })
                ->required()
                ->columns(2),
            Select::make('locale')
                ->label(__('admin.profile.locale'))
                ->options(collect(config('qalam.locales'))->map(fn (array $locale) => $locale['name'])->all())
                ->default(config('app.locale'))
                ->required()
                ->native(false),
            TextInput::make('password')
                ->label(__('admin.users.password'))
                ->password()
                ->revealable()
                ->rule(Password::defaults())
                ->required(fn (string $operation) => $operation === 'create')
                ->dehydrated(fn (?string $state) => filled($state))
                ->extraInputAttributes(['dir' => 'ltr']),
        ], $schema)));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => Hooks::applyTypedFilters(Builder::class, 'admin.users.query', $query))
            ->columns(HookedComponents::columns(Hooks::applyTypedFilters('array', 'admin.users.columns', [
                TextColumn::make('name')
                    ->label(__('admin.users.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label(__('admin.users.email'))
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label(__('admin.users.role'))
                    ->badge()
                    ->formatStateUsing(fn (string $state) => \App\Core\Users\Roles::label($state)),
                TextColumn::make('last_login_at')
                    ->label(__('admin.users.last_login'))
                    ->formatStateUsing(fn ($state) => qalam_admin_date($state))
                    ->sortable(),
            ], $table)))
            ->filters(HookedComponents::filters(Hooks::applyTypedFilters('array', 'admin.users.filters', [
                SelectFilter::make('roles')
                    ->label(__('admin.users.role'))
                    ->relationship('roles', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Role $record) => \App\Core\Users\Roles::label($record->name)),
            ], $table)))
            ->recordActions(HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.users.actions', [
                EditAction::make(),
                DeleteAction::make(),
            ], $table)))
            ->toolbarActions(HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.users.bulk_actions', [], $table)))
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
