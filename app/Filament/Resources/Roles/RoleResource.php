<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles;

use App\Core\Users\Roles;
use App\Filament\Resources\Concerns\HookedComponents;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Plugins\Hooks;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;
use UnitEnum;

/** System -> Roles: what each role may do. The admin role always has everything. */
class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static ?string $slug = 'roles';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?int $navigationSort = 81;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('permissions.title');
    }

    public static function getModelLabel(): string
    {
        return __('permissions.role');
    }

    public static function getPluralModelLabel(): string
    {
        return __('permissions.title');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->hasRole('admin');
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny() && $record->name !== 'admin';
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny() && ! in_array($record->name, Roles::BUILT_IN, true) && ! $record->users()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        $areas = [];

        foreach (Roles::permissionGroups() as $area => $permissions) {
            $areas[] = CheckboxList::make('perm_'.$area)->label(Roles::areaLabel($area))->options($permissions)->columns(2)->bulkToggleable();
        }

        return $schema->components(HookedComponents::schema(Hooks::applyTypedFilters('array', 'admin.roles.form', [
            Section::make()->columns(3)->columnSpanFull()->schema([
                TextInput::make('name')->label(__('permissions.key'))->helperText(__('permissions.key_help'))->required()->maxLength(40)
                    ->regex('/^[a-z][a-z0-9_]{1,39}$/')->unique(ignoreRecord: true)->extraInputAttributes(['dir' => 'ltr'])
                    ->disabled(fn (?Role $record) => $record && in_array($record->name, Roles::BUILT_IN, true))->dehydrated(fn (?Role $record) => ! $record || ! in_array($record->name, Roles::BUILT_IN, true)),
                TextInput::make('label_ar')->label(__('permissions.label_ar'))->maxLength(60)->hidden(fn (?Role $record) => $record && in_array($record->name, Roles::BUILT_IN, true)),
                TextInput::make('label_en')->label(__('permissions.label_en'))->maxLength(60)->extraInputAttributes(['dir' => 'ltr'])->hidden(fn (?Role $record) => $record && in_array($record->name, Roles::BUILT_IN, true)),
            ]),
            Section::make(__('permissions.what_it_can_do'))->description(__('permissions.what_help'))->columnSpanFull()->schema($areas),
        ], $schema)));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => Hooks::applyTypedFilters(Builder::class, 'admin.roles.query', $query))
            ->columns(HookedComponents::columns(Hooks::applyTypedFilters('array', 'admin.roles.columns', [
                TextColumn::make('name')->label(__('permissions.role'))->formatStateUsing(fn (string $state) => Roles::label($state))->weight('bold')
                    ->description(fn (Role $record) => $record->name === 'admin' ? __('permissions.admin_locked') : null),
                TextColumn::make('permissions_count')->label(__('permissions.count'))->counts('permissions')
                    ->formatStateUsing(fn ($state, Role $record) => $record->name === 'admin' ? __('permissions.everything') : (string) $state),
                TextColumn::make('users_count')->label(__('permissions.users'))->counts('users'),
            ], $table)))
            ->filters(HookedComponents::filters(Hooks::applyTypedFilters('array', 'admin.roles.filters', [], $table)))
            ->recordActions(HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.roles.actions', [EditAction::make(), DeleteAction::make()->visible(fn (Role $record) => static::canDelete($record))], $table)))
            ->toolbarActions(HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.roles.bulk_actions', [], $table)));
    }

    /** Splits the chosen permissions out of the per-area checkbox lists. */
    public static function permissionsFrom(array $data): array
    {
        $chosen = [];

        foreach ($data as $key => $value) {
            if (str_starts_with((string) $key, 'perm_')) {
                $chosen = array_merge($chosen, (array) $value);
            }
        }

        return array_values(array_unique($chosen));
    }

    public static function fillFrom(Role $role): array
    {
        $data = ['name' => $role->name, 'label_ar' => Roles::labels($role->name)['ar'] ?? '', 'label_en' => Roles::labels($role->name)['en'] ?? ''];
        $has = $role->permissions->pluck('name')->all();

        foreach (Roles::permissionGroups() as $area => $permissions) {
            $data['perm_'.$area] = array_values(array_intersect(array_keys($permissions), $has));
        }

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
