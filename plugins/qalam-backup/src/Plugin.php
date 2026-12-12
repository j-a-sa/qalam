<?php

namespace QalamBackup;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamBackup\Filament\CloudPage;

/**
 * Qalam Backup 2.0: Google Drive, Dropbox and OneDrive as remote storage for Qalam's built-in backups. Each
 * provider is offered on the Backups page through the `backups.remotes` filter; the connection (the site
 * owner's own OAuth app) is set up on this plugin's Cloud backups page.
 */
class Plugin extends BasePlugin
{
    public function boot(): void
    {
        Hooks::filter('backups.remotes', function (array $remotes) {
            foreach (OAuth::providers() as $key => $class) {
                $remotes[$key] = [
                    'label' => $class::label(),
                    'make' => fn () => OAuth::remote($key),
                    'settings' => CloudPage::getUrl(panel: 'admin'),
                ];
            }

            return $remotes;
        });
    }

    public function adminPages(): array
    {
        return [CloudPage::class];
    }
}
