<?php

namespace QalamBackup\Filament;

use App\Core\Backup\BackupConfig;
use App\Filament\Pages\BackupPage;
use BackedEnum;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use QalamBackup\Config;
use QalamBackup\OAuth;
use Throwable;
use UnitEnum;

/** Connects Google Drive, Dropbox or OneDrive with the site owner's own OAuth app, for Qalam's backups. */
class CloudPage extends Page
{
    protected static ?string $slug = 'qalam-backup';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cloud-arrow-up';

    protected static ?int $navigationSort = 33;

    protected string $view = 'qalam-backup::page';

    public ?array $data = [];

    private const OAUTH_KEYS = ['oauth_token', 'oauth_provider', 'oauth_client', 'oauth_connected_at'];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.site');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-backup::messages.title');
    }

    public function getTitle(): string
    {
        return __('qalam-backup::messages.title');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->hasRole('admin') && ! $user->isDemoAdmin();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill(array_merge(Arr::except(Config::get(), self::OAUTH_KEYS), ['password' => '', 'redirect_uri' => OAuth::redirectUri()]));
    }

    /** Whether the saved provider is connected, and whether the Backups page sends archives to it. */
    public function connection(): array
    {
        $c = Config::get();
        $class = OAuth::providers()[$c['remote']] ?? null;

        return [
            'remote' => $c['remote'],
            'connected' => Config::connected($c),
            'provider' => $class ? $class::label() : '',
            'since' => $c['oauth_connected_at'] ? qalam_admin_date($c['oauth_connected_at']) : null,
            'in_use' => BackupConfig::get()['remote'] === $c['remote'],
            'backups_url' => BackupPage::canAccess() ? BackupPage::getUrl() : null,
        ];
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-backup::messages.'.$key);

        return $schema
            ->statePath('data')
            ->components([
                Section::make($t('provider'))->description($t('provider_help'))->columns(2)->schema([
                    Radio::make('remote')->hiddenLabel()->options(array_map(fn (string $class) => $class::label(), OAuth::providers()))->in(array_keys(OAuth::providers()))->required()->inline()->live()->columnSpanFull(),
                    TextInput::make('redirect_uri')->label($t('oauth_redirect_uri'))->helperText(fn (Get $get) => $t('oauth_app_help_'.$get('remote')))
                        ->readOnly()->dehydrated(false)->copyable()->columnSpanFull()->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('username')->label($t('client_id'))->required()->maxLength(190)->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'off']),
                    TextInput::make('password')->label($t('client_secret'))->password()->revealable()->maxLength(190)
                        ->helperText(fn () => Config::hasPassword() ? $t('client_secret_saved') : null)
                        ->required(fn () => ! Config::hasPassword())
                        ->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'new-password']),
                    TextInput::make('folder')->label($t('cloud_folder'))->helperText($t('cloud_folder_help'))->maxLength(190)->placeholder('Qalam backups'),
                    TextInput::make('tenant')->label($t('tenant'))->helperText($t('tenant_help'))->visible(fn (Get $get) => $get('remote') === 'onedrive')->maxLength(63)->placeholder('common')->extraInputAttributes(['dir' => 'ltr']),
                ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = Arr::except($this->form->getState(), [...self::OAUTH_KEYS, 'redirect_uri']);

        if (trim((string) ($state['password'] ?? '')) === '') {
            unset($state['password']);
        }

        Config::save($state);
        $this->data['password'] = '';
        Notification::make()->title(__('qalam-backup::messages.saved'))->success()->send();
    }

    /** Saves the settings, then sends the administrator to the provider's consent screen. */
    public function connectRemote(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->save();

        try {
            $url = OAuth::start(Config::get(), auth()->id());
        } catch (Throwable $e) {
            Notification::make()->title(__('qalam-backup::messages.oauth_failed'))->body($e->getMessage())->danger()->send();

            return;
        }

        $this->redirect($url);
    }

    /** Forgets the refresh token; access can also be removed in the provider's account settings. */
    public function disconnectRemote(): void
    {
        abort_unless(static::canAccess(), 403);
        OAuth::disconnect();
        Notification::make()->title(__('qalam-backup::messages.oauth_disconnected'))->body(__('qalam-backup::messages.oauth_disconnected_detail'))->success()->send();
    }

    /** Makes the Backups page send its archives to the connected provider. */
    public function useForBackups(): void
    {
        abort_unless(static::canAccess(), 403);
        BackupConfig::save(['remote' => Config::get()['remote']]);
        Notification::make()->title(__('qalam-backup::messages.in_use_saved'))->success()->send();
    }

    public function testRemote(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->save();

        try {
            $remote = OAuth::remote(Config::get()['remote']);
            $count = count($remote->list());
            $remote->close();
            Notification::make()->title(__('qalam-backup::messages.remote_ok', ['count' => $count]))->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title(__('qalam-backup::messages.remote_failed'))->body($e->getMessage())->danger()->send();
        }
    }
}
