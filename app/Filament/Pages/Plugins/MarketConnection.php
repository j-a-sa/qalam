<?php

declare(strict_types=1);

namespace App\Filament\Pages\Plugins;

use App\Filament\Concerns\InAdminHub;
use App\Marketplace\SiteConnection;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

class MarketConnection extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'plugins/market-connection';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-link';

    protected static ?int $navigationSort = 77;

    protected string $view = 'admin.market-connection';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('market.connect.title');
    }

    public function getTitle(): string
    {
        return __('market.connect.title');
    }

    public static function canAccess(): bool
    {
        return ! config('qalam.demo.enabled') && (auth()->user()?->can('plugins.manage') ?? false);
    }

    public function connect(SiteConnection $connection): void
    {
        abort_unless(static::canAccess(), 403);

        if ($connection->connected()) {
            return;
        }

        $error = $connection->start();

        if ($error !== null) {
            Notification::make()->title(__('market.connect.errors.'.$error))->danger()->send();

            return;
        }

        Notification::make()->title(__('market.connect.started'))->success()->send();
    }

    public function check(SiteConnection $connection): void
    {
        abort_unless(static::canAccess(), 403);

        $status = $connection->claim();

        match ($status) {
            'connected' => Notification::make()->title(__('market.connect.connected'))->success()->send(),
            'pending' => Notification::make()->title(__('market.connect.still_pending'))->warning()->send(),
            'expired', 'none' => Notification::make()->title(__('market.connect.errors.expired'))->warning()->send(),
            default => Notification::make()->title(__('market.connect.errors.'.$status))->danger()->send(),
        };
    }

    public function cancel(SiteConnection $connection): void
    {
        abort_unless(static::canAccess(), 403);

        $connection->cancel();
    }

    public function disconnect(SiteConnection $connection): void
    {
        abort_unless(static::canAccess(), 403);

        $error = $connection->disconnect();

        if ($error !== null) {
            Notification::make()->title(__('market.connect.errors.'.$error))->danger()->send();

            return;
        }

        Notification::make()->title(__('market.connect.disconnected'))->success()->send();
    }

    public function getViewData(): array
    {
        $connection = app(SiteConnection::class);

        return [
            'connection' => $connection->connection(),
            'pending' => $connection->connection() === null ? $connection->pending() : null,
        ];
    }
}
