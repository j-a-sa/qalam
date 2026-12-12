<?php

declare(strict_types=1);

namespace App\Filament\Resources\AuditLog;

use App\Core\Audit\Audit;
use App\Filament\Concerns\InAdminHub;
use App\Filament\Resources\AuditLog\Pages\ListAuditLog;
use App\Models\ActivityLog;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use UnitEnum;

class AuditLogResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = ActivityLog::class;

    protected static ?string $slug = 'security/audit-log';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-finger-print';

    protected static ?int $navigationSort = 74;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('security.audit.title');
    }

    public static function getModelLabel(): string
    {
        return __('security.audit.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('security.audit.title');
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->hasRole('admin') && ! $user->isDemoAdmin();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function actions(): array
    {
        return Cache::remember('qalam.audit.actions', 300, fn () => ActivityLog::query()->distinct()->orderBy('action')->limit(500)->pluck('action', 'action')->all());
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('security.audit.'.$key);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label($t('when'))->dateTime()->since()->sortable(),
                TextColumn::make('user_name')->label($t('user'))->placeholder($t('system'))->searchable(),
                TextColumn::make('action')->label($t('action'))->badge()->searchable()
                    ->color(fn (string $state) => match (true) {
                        str_contains($state, 'deleted'), str_contains($state, 'failed'), str_contains($state, 'lockout'), str_contains($state, 'problems') => 'danger',
                        str_contains($state, 'created'), str_ends_with($state, '.login') => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('source')->label($t('source'))->badge()->color('gray')
                    ->formatStateUsing(fn (?string $state) => __('security.audit.sources.'.($state ?: 'web'))),
                TextColumn::make('subject')->label($t('subject'))->placeholder('—')->searchable()->limit(60)->wrap(),
                TextColumn::make('ip')->label($t('ip'))->placeholder('—')->fontFamily('mono')->searchable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('action')->label($t('action'))->options(fn () => static::actions())->searchable(),
                SelectFilter::make('user_id')->label($t('user'))->searchable()
                    ->getSearchResultsUsing(fn (string $search) => User::query()->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')->limit(30)->pluck('name', 'id')->all())
                    ->getOptionLabelUsing(fn ($value) => User::query()->whereKey($value)->value('name')),
                SelectFilter::make('source')->label($t('source'))->options(collect(Audit::SOURCES)->mapWithKeys(fn (string $s) => [$s => __('security.audit.sources.'.$s)])->all()),
                Filter::make('date')
                    ->schema([
                        DatePicker::make('from')->label($t('from')),
                        DatePicker::make('until')->label($t('until')),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->where('created_at', '>=', $date.' 00:00:00'))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->where('created_at', '<=', $date.' 23:59:59'))),
            ])
            ->recordActions([
                Action::make('details')
                    ->label($t('details'))
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (ActivityLog $record) => $record->action)
                    ->modalContent(fn (ActivityLog $record) => view('admin.security.audit-entry', ['entry' => $record]))
                    ->modalSubmitAction(false),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLog::route('/')];
    }
}
