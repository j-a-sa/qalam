<?php

namespace QalamSmtp\Filament;

use App\Core\Settings\Settings;
use App\Filament\Concerns\InAdminHub;
use App\Filament\Pages\SiteSettings;
use App\Filament\Support\AdminHubs;
use App\Plugins\PluginManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use QalamSmtp\Http\OAuthController;
use QalamSmtp\Models\LogEntry;
use QalamSmtp\Models\OAuthAccount;
use QalamSmtp\OAuth;
use QalamSmtp\Presets;
use Throwable;
use UnitEnum;

class SmtpPage extends Page implements HasTable
{
    use InAdminHub;
    use InteractsWithTable;

    protected static ?string $slug = 'qalam-smtp';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static ?int $navigationSort = 72;

    protected string $view = 'qalam-smtp::page';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.site');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-smtp::messages.tab_status');
    }

    public function getTitle(): string
    {
        return __('qalam-smtp::messages.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function routes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        parent::routes($panel, $configuration);

        Route::get('/qalam-smtp/oauth', [OAuthController::class, 'callback'])->middleware('throttle:20,1')->name(OAuth::ROUTE);
    }

    /** The stored client secret, when the form names the same app as the connected mailbox. */
    private static function storedSecret(?string $provider, ?string $clientId): ?string
    {
        $account = OAuthAccount::current();

        if (! $account || $account->provider !== $provider || $account->client_id !== trim((string) $clientId)) {
            return null;
        }

        try {
            return filled($account->client_secret) ? $account->client_secret : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => __('qalam-smtp::messages.'.$key);

        return [
            Action::make('preset')
                ->label($t('preset'))
                ->icon('heroicon-o-sparkles')
                ->schema([
                    Select::make('preset')->label($t('provider'))->options(collect(Presets::all())->map(fn ($p) => $p['label'])->all())->required()->native(false),
                ])
                ->action(function (array $data) use ($t) {
                    $preset = Presets::all()[$data['preset']] ?? null;
                    abort_unless($preset && static::canAccess(), 403);

                    $oauth = $preset['oauth'] ?? null;
                    $account = $oauth ? OAuthAccount::current() : null;

                    app(Settings::class)->setMany([
                        'mail.mailer' => 'smtp',
                        'mail.host' => $preset['host'],
                        'mail.port' => $preset['port'],
                        'mail.encryption' => $preset['encryption'],
                        OAuth::SETTING => $account?->connected() && $account->provider === $oauth ? $oauth : null,
                    ]);

                    Notification::make()->title($t('preset_applied'))->body($t($oauth ? 'oauth_preset_next' : 'preset_next'))->success()->send();
                }),
            Action::make('connect')
                ->label($t('oauth_connect'))
                ->icon('heroicon-o-link')
                ->visible(fn () => ! config('qalam.demo.enabled'))
                ->modalHeading($t('oauth_connect_heading'))
                ->modalDescription(fn () => __('qalam-smtp::messages.oauth_redirect_help', ['uri' => OAuth::redirectUri()]))
                ->modalSubmitActionLabel($t('oauth_continue'))
                ->schema([
                    Select::make('provider')->label($t('provider'))
                        ->options(collect(OAuth::providers())->map(fn ($p) => Presets::all()[$p['preset']]['label'])->all())
                        ->default(fn () => OAuthAccount::current()?->provider ?? (app(Settings::class)->get('mail.host') === 'smtp.office365.com' ? 'microsoft' : 'google'))
                        ->required()->live()->native(false),
                    TextInput::make('email')->label($t('oauth_email'))->helperText($t('oauth_email_help'))->email()->required()->maxLength(255)
                        ->default(fn () => OAuthAccount::current()?->email ?? app(Settings::class)->get('mail.username'))
                        ->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('client_id')->label($t('oauth_client_id'))->required()->maxLength(500)
                        ->default(fn () => OAuthAccount::current()?->client_id)
                        ->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'off']),
                    TextInput::make('client_secret')->label($t('oauth_client_secret'))->password()->revealable()->maxLength(500)
                        ->required(fn (Get $get) => static::storedSecret($get('provider'), $get('client_id')) === null)
                        ->helperText(fn (Get $get) => static::storedSecret($get('provider'), $get('client_id')) === null ? null : $t('oauth_secret_keep'))
                        ->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'off']),
                    TextInput::make('tenant')->label($t('oauth_tenant'))->helperText($t('oauth_tenant_help'))->maxLength(100)
                        ->regex('/^[A-Za-z0-9][A-Za-z0-9.-]{0,99}$/')
                        ->default(fn () => OAuthAccount::current()?->tenant ?? 'common')
                        ->visible(fn (Get $get) => $get('provider') === 'microsoft')
                        ->extraInputAttributes(['dir' => 'ltr']),
                ])
                ->action(function (array $data, self $livewire) use ($t) {
                    abort_unless(static::canAccess() && ! config('qalam.demo.enabled') && OAuth::provider($data['provider'] ?? null), 403);

                    $secret = filled($data['client_secret'] ?? null) ? trim((string) $data['client_secret']) : static::storedSecret($data['provider'], $data['client_id'] ?? null);

                    if ($secret === null) {
                        Notification::make()->title($t('oauth_failed'))->body($t('oauth_secret_missing'))->danger()->send();

                        return;
                    }

                    $livewire->redirect(OAuth::start([
                        'provider' => (string) $data['provider'],
                        'email' => trim((string) $data['email']),
                        'client_id' => trim((string) $data['client_id']),
                        'client_secret' => $secret,
                        'tenant' => $data['tenant'] ?? null,
                    ], (int) auth()->id()));
                }),
            Action::make('disconnect')
                ->label($t('oauth_disconnect'))
                ->icon('heroicon-o-link-slash')
                ->color('danger')
                ->visible(fn () => OAuthAccount::current() !== null)
                ->requiresConfirmation()
                ->modalDescription($t('oauth_disconnect_confirm'))
                ->action(function () use ($t) {
                    abort_unless(static::canAccess(), 403);

                    OAuth::disconnect();

                    Notification::make()->title($t('oauth_disconnected'))->body($t('oauth_disconnected_next'))->success()->send();
                }),
            Action::make('test')
                ->label($t('send_test'))
                ->icon('heroicon-o-paper-airplane')
                ->schema([
                    TextInput::make('to')->label($t('send_to'))->email()->required()->default(auth()->user()?->email),
                ])
                ->action(function (array $data) use ($t) {
                    abort_unless(static::canAccess(), 403);

                    try {
                        Mail::raw($t('test_body'), fn ($message) => $message->to($data['to'])->subject($t('test_subject')));
                        Notification::make()->title($t('test_ok'))->success()->send();
                    } catch (Throwable $e) {
                        LogEntry::query()->where('status', LogEntry::SENDING)->latest('id')->limit(1)->update(['status' => LogEntry::FAILED, 'error' => mb_substr($e->getMessage(), 0, 2000)]);
                        Notification::make()->title($t('test_failed'))->body(mb_substr($e->getMessage(), 0, 400))->danger()->persistent()->send();
                    }
                }),
            Action::make('settings')
                ->label($t('edit_credentials'))
                ->color('gray')
                ->url(fn () => SiteSettings::getUrl(['tab' => SiteSettings::MAIL_TAB])),
        ];
    }

    public function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-smtp::messages.'.$key);

        return $table
            ->query(LogEntry::query())
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label($t('time'))->dateTime()->sortable(),
                TextColumn::make('to')->label($t('to'))->searchable()->limit(40),
                TextColumn::make('subject')->label($t('subject'))->searchable()->limit(50),
                TextColumn::make('status')->label($t('status'))->badge()
                    ->formatStateUsing(fn (string $state) => $t('statuses.'.$state))
                    ->color(fn (string $state) => match ($state) { LogEntry::SENT => 'success', LogEntry::FAILED => 'danger', default => 'warning' })
                    ->tooltip(fn (LogEntry $record) => $record->error),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('status'))->options([
                    LogEntry::SENT => $t('statuses.sent'),
                    LogEntry::FAILED => $t('statuses.failed'),
                    LogEntry::SENDING => $t('statuses.sending'),
                ]),
            ]);
    }

    public function getViewData(): array
    {
        $mail = app(Settings::class)->group('mail');
        $account = OAuthAccount::current();

        return [
            'mailer' => (string) ($mail['mailer'] ?? config('mail.default')),
            'host' => (string) ($mail['host'] ?? ''),
            'port' => (string) ($mail['port'] ?? ''),
            'encryption' => (string) ($mail['encryption'] ?? ''),
            'username' => (string) ($mail['username'] ?? ''),
            'hasPassword' => filled($mail['password'] ?? null),
            'oauthActive' => OAuth::active(),
            'oauthProvider' => $account ? (Presets::all()[OAuth::provider($account->provider)['preset'] ?? '']['label'] ?? $account->provider) : null,
            'oauthEmail' => $account?->email,
            'oauthConnected' => (bool) $account?->connected(),
            'oauthError' => $account?->error,
            'oauthErrorAt' => $account?->error_at,
            'redirectUri' => OAuth::redirectUri(),
            'demo' => (bool) config('qalam.demo.enabled'),
            'logging' => (bool) app(PluginManager::class)->instance('qalam-smtp')?->setting('log_enabled', true),
            'logSettingsUrl' => AdminHubs::pluginSettingsUrl('qalam-smtp'),
            'from' => (string) config('mail.from.address'),
            'sent' => LogEntry::query()->where('status', LogEntry::SENT)->where('created_at', '>=', now()->subDay())->count(),
            'failed' => LogEntry::query()->where('status', LogEntry::FAILED)->where('created_at', '>=', now()->subDay())->count(),
        ];
    }
}
