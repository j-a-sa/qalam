<?php

declare(strict_types=1);

namespace App\Filament\Pages\Security;

use App\Core\Security\FileIntegrity;
use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

class CoreFiles extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'security/core-files';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    protected static ?int $navigationSort = 74;

    protected string $view = 'admin.security.core-files';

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
        return __('security.integrity.title');
    }

    public function getTitle(): string
    {
        return __('security.integrity.heading');
    }

    public function getSubheading(): ?string
    {
        return __('security.integrity.lead');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('check')
                ->label(__('security.integrity.check'))
                ->icon('heroicon-o-arrow-path')
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    FileIntegrity::check();
                    Notification::make()->title(__('security.integrity.checked'))->success()->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        return ['result' => FileIntegrity::last()];
    }
}
