<?php

namespace QalamSeo\Filament\Resources\NotFound;

use App\Filament\Concerns\HasFeatureToggle;
use App\Filament\Concerns\InAdminHub;
use App\Filament\Support\AdminHubs;
use App\Plugins\PluginManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamSeo\Filament\Resources\NotFound\Pages\ListNotFound;
use QalamSeo\Filament\Resources\Redirects\RedirectResource;
use QalamSeo\Models\NotFound;
use QalamSeo\Models\Redirect;
use UnitEnum;

class NotFoundResource extends Resource
{
    use HasFeatureToggle;
    use InAdminHub;

    protected static ?string $model = NotFound::class;

    protected static ?string $slug = 'qalam-seo/404';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?int $navigationSort = 81;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.site');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-seo::messages.not_found');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-seo::messages.not_found');
    }

    public static function canViewAny(): bool
    {
        return RedirectResource::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-seo::messages.'.$key);

        return $table
            ->columns([
                TextColumn::make('path')->label($t('path'))->searchable()->fontFamily('mono')->limit(60),
                TextColumn::make('hits')->label($t('hits'))->numeric()->sortable(),
                TextColumn::make('referrer')->label($t('referrer'))->limit(40)->placeholder('—'),
                TextColumn::make('last_seen_at')->label($t('last_seen'))->since()->sortable(),
            ])
            ->defaultSort('hits', 'desc')
            ->recordActions([
                Action::make('redirect')
                    ->label($t('fix'))
                    ->icon('heroicon-o-arrow-uturn-right')
                    ->schema([
                        TextInput::make('to_url')->label($t('to'))->helperText($t('to_help'))->required()->maxLength(1000)->extraInputAttributes(['dir' => 'ltr']),
                        Select::make('status')->label($t('type'))->options(RedirectResource::statuses())->default(301)->required()->native(false),
                    ])
                    ->action(function (NotFound $record, array $data) use ($t) {
                        Redirect::query()->updateOrCreate(['from_path' => Redirect::normalize($record->path)], ['to_url' => $data['to_url'], 'status' => (int) $data['status'], 'is_active' => true]);
                        $record->delete();
                        Notification::make()->title($t('fixed'))->success()->send();
                    }),
                DeleteAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListNotFound::route('/')];
    }

    public static function featureIsOn(): bool
    {
        return (bool) app(PluginManager::class)->instance('qalam-seo')?->setting('log_404', true);
    }

    public static function featureSettingsUrl(): ?string
    {
        return AdminHubs::pluginSettingsUrl('qalam-seo');
    }
}
