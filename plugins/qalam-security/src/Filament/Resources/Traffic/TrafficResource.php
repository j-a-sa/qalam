<?php

namespace QalamSecurity\Filament\Resources\Traffic;

use App\Filament\Concerns\HasFeatureToggle;
use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use QalamSecurity\Blocker;
use QalamSecurity\Config;
use QalamSecurity\Filament\Resources\Traffic\Pages\ListTraffic;
use QalamSecurity\Filament\SecurityPage;
use QalamSecurity\Models\TrafficEntry;
use QalamSecurity\Traffic;
use UnitEnum;

class TrafficResource extends Resource
{
    use InAdminHub;
    use HasFeatureToggle;

    protected static ?string $model = TrafficEntry::class;

    protected static ?string $slug = 'qalam-security/traffic';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-signal';

    protected static ?int $navigationSort = 22;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-security::messages.traffic');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-security::messages.traffic');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-security::messages.'.$key);

        return $table
            ->defaultSort('id', 'desc')
            ->poll('10s')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->emptyStateDescription(fn () => Traffic::enabled() ? null : $t('traffic_off'))
            ->columns([
                TextColumn::make('created_at')->label($t('when'))->dateTime()->since(),
                TextColumn::make('kind')->label($t('traffic_kind'))->badge()
                    ->formatStateUsing(fn (string $state) => TrafficEntry::kinds()[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) { 'blocked' => 'danger', 'not_found' => 'warning', 'login' => 'info', default => 'gray' }),
                TextColumn::make('path')->label($t('traffic_path'))->limit(60)->tooltip(fn (TrafficEntry $record) => $record->referrer ? $t('traffic_referrer').': '.$record->referrer : null)
                    ->extraAttributes(['dir' => 'ltr'])->searchable(),
                TextColumn::make('status')->label($t('traffic_status'))->fontFamily('mono'),
                TextColumn::make('ip')->label('IP')->placeholder('—')->fontFamily('mono')->searchable(),
                TextColumn::make('user_agent')->label($t('traffic_agent'))->placeholder('—')->limit(40)->tooltip(fn (TrafficEntry $record) => $record->user_agent)
                    ->description(fn (TrafficEntry $record) => $record->is_bot ? $t('traffic_bot') : null)->extraAttributes(['dir' => 'ltr'])->toggleable(),
                TextColumn::make('user.name')->label($t('user'))->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('kind')->label($t('traffic_kind'))->options(TrafficEntry::kinds()),
                SelectFilter::make('visitor')->label($t('traffic_visitor'))->options(['humans' => $t('traffic_humans'), 'bots' => $t('traffic_bots')])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'humans' => $query->where('is_bot', false),
                        'bots' => $query->where('is_bot', true),
                        default => $query,
                    }),
                SelectFilter::make('period')->label($t('traffic_period'))->options(['hour' => $t('traffic_hour'), 'day' => $t('traffic_day')])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'hour' => $query->where('created_at', '>=', now()->subHour()),
                        'day' => $query->where('created_at', '>=', now()->subDay()),
                        default => $query,
                    }),
            ])
            ->recordActions([
                Action::make('blockIp')->label($t('traffic_block'))->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn (TrafficEntry $record) => ! config('qalam.demo.enabled') && $record->ip !== null && Traffic::blockRule($record->ip) !== null)
                    ->requiresConfirmation()
                    ->modalDescription(fn (TrafficEntry $record) => __('qalam-security::messages.traffic_block_confirm', ['rule' => Traffic::blockRule((string) $record->ip)]))
                    ->action(fn (TrafficEntry $record) => static::block($record)),
            ]);
    }

    public static function block(TrafficEntry $record): void
    {
        abort_unless(static::canViewAny() && ! config('qalam.demo.enabled'), 403);
        $rule = Traffic::blockRule((string) $record->ip);

        if ($rule === null) {
            return;
        }

        $rules = Blocker::ips(array_merge(Blocker::ips(Config::get()['blocked_ips']), [$rule]));

        if (Blocker::reason(request(), array_replace(Config::get(), ['blocked_ips' => implode("\n", $rules)])) !== null) {
            Notification::make()->title(__('qalam-security::messages.blocking_self'))->danger()->persistent()->send();

            return;
        }

        Config::save(['blocked_ips' => implode("\n", $rules)]);
        \App\Core\Audit\Audit::record('security.blocked', null, ['rule' => $rule]);
        Notification::make()->title(__('qalam-security::messages.traffic_blocked', ['rule' => $rule]))->success()->send();
    }

    public static function getPages(): array
    {
        return ['index' => ListTraffic::route('/')];
    }

    public static function featureIsOn(): bool
    {
        return Traffic::enabled();
    }

    public static function featureSettingsUrl(): ?string
    {
        return SecurityPage::canAccess() ? SecurityPage::getUrl() : null;
    }
}
