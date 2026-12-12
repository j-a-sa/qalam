<?php

namespace QalamSocialShare\Filament;

use App\Core\System\SchedulerHeartbeat;
use App\Filament\Pages\Plugins\PluginSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Route;
use QalamSocialShare\Auto\Channels;
use QalamSocialShare\Auto\Channels\Channel;
use QalamSocialShare\Auto\Composer;
use QalamSocialShare\Auto\Outbox;
use QalamSocialShare\Auto\ShareException;
use QalamSocialShare\Auto\XOAuth;
use QalamSocialShare\Http\OAuthController;
use QalamSocialShare\Models\Account;
use QalamSocialShare\Models\Share;
use Throwable;
use UnitEnum;

/**
 * Connected social accounts and the recent shares. Secrets are write-only here: a saved token is never
 * put back into a form, and leaving its field blank keeps it.
 */
class AutoPostPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'qalam-social-share';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?int $navigationSort = 73;

    protected string $view = 'qalam-social-share::page';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.site');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-social-share::auto.title');
    }

    public function getTitle(): string
    {
        return __('qalam-social-share::auto.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function routes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        parent::routes($panel, $configuration);

        Route::get('/qalam-social-share/oauth/x', [OAuthController::class, 'x'])->middleware('throttle:20,1')->name(XOAuth::ROUTE);
    }

    private static function guard(): void
    {
        abort_unless(static::canAccess() && ! config('qalam.demo.enabled'), 403);
    }

    private static function channel(array $arguments): Channel
    {
        return Channels::get((string) ($arguments['network'] ?? '')) ?? abort(404);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('settings')
                ->label(__('qalam-social-share::auto.settings'))
                ->icon('heroicon-o-cog-6-tooth')
                ->color('gray')
                ->visible(fn () => auth()->user()?->can('plugins.manage') ?? false)
                ->url(fn () => PluginSettings::getUrl(['plugin' => 'qalam-social-share'])),
        ];
    }

    public function connectAction(): Action
    {
        $t = fn (string $key, array $replace = []) => __('qalam-social-share::auto.'.$key, $replace);

        return Action::make('connect')
            ->label(fn (array $arguments) => Account::for((string) ($arguments['network'] ?? '')) ? $t('edit') : $t('connect'))
            ->icon('heroicon-o-link')
            ->size('sm')
            ->visible(fn () => ! config('qalam.demo.enabled'))
            ->modalHeading(fn (array $arguments) => $t('connect_heading', ['network' => Channels::get((string) ($arguments['network'] ?? ''))?->label() ?? '']))
            ->modalDescription(fn (array $arguments) => $t('help.'.($arguments['network'] ?? ''), ['uri' => XOAuth::redirectUri()]))
            ->modalSubmitActionLabel(fn (array $arguments) => Channels::get((string) ($arguments['network'] ?? ''))?->oauth() ? $t('continue') : $t('save'))
            ->fillForm(function (array $arguments) {
                $account = Account::for((string) ($arguments['network'] ?? ''));
                $values = ['auto' => $account?->auto ?? true];

                foreach (static::channel($arguments)->fields() as $name => $field) {
                    if (empty($field['secret'])) {
                        $values[$name] = $account?->option($name);
                    }
                }

                return $values;
            })
            ->schema(function (array $arguments) use ($t) {
                $channel = static::channel($arguments);
                $account = Account::for($channel->key());
                $components = [];

                foreach ($channel->fields() as $name => $field) {
                    $saved = ! empty($field['secret']) && $account?->secret($name) !== '' && $account !== null;
                    $input = TextInput::make($name)
                        ->label($t('fields.'.$channel->key().'.'.$name))
                        ->maxLength(500)
                        ->required(! empty($field['required']) && ! $saved)
                        ->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'off']);

                    if (! empty($field['secret'])) {
                        $input->password()->revealable()->helperText($saved ? $t('secret_keep') : null);
                    }

                    $components[] = $input;
                }

                $components[] = Toggle::make('auto')->label($t('auto'))->helperText($t('auto_help'))->default(true);

                return $components;
            })
            ->action(function (array $arguments, array $data, self $livewire) use ($t) {
                static::guard();

                $channel = static::channel($arguments);
                $account = Account::for($channel->key()) ?? new Account(['network' => $channel->key()]);

                try {
                    $channel->configure($account, $data);
                } catch (ShareException $e) {
                    Notification::make()->title($t('connect_failed'))->body($e->getMessage())->danger()->send();

                    return;
                }

                if ($channel->oauth()) {
                    $sameApp = $account->exists && $account->option('client_id') === trim((string) $data['client_id']);
                    $secret = filled($data['client_secret'] ?? null) ? trim((string) $data['client_secret']) : ($sameApp ? $account->secret('client_secret') : '');

                    if ($secret === '') {
                        Notification::make()->title($t('connect_failed'))->body($t('errors.secret_missing'))->danger()->send();

                        return;
                    }

                    $livewire->redirect(XOAuth::start(trim((string) $data['client_id']), $secret, (bool) ($data['auto'] ?? true), (int) auth()->id()));

                    return;
                }

                foreach ($channel->fields() as $name => $field) {
                    if (! empty($field['secret']) && ! empty($field['required']) && $account->secret($name) === '') {
                        Notification::make()->title($t('connect_failed'))->body($t('errors.secret_missing'))->danger()->send();

                        return;
                    }
                }

                $account->fill(['auto' => (bool) ($data['auto'] ?? true), 'status' => Account::CONNECTED, 'error' => null, 'error_at' => null, 'connected_at' => now()])->save();

                Notification::make()->title($t('connected', ['network' => $channel->label()]))->body($t('connected_next'))->success()->send();
            });
    }

    public function testAction(): Action
    {
        $t = fn (string $key, array $replace = []) => __('qalam-social-share::auto.'.$key, $replace);

        return Action::make('test')
            ->label($t('test.action'))
            ->icon('heroicon-o-paper-airplane')
            ->color('gray')
            ->size('sm')
            ->visible(fn () => ! config('qalam.demo.enabled'))
            ->requiresConfirmation()
            ->modalDescription($t('test.confirm'))
            ->action(function (array $arguments) use ($t) {
                static::guard();

                $channel = static::channel($arguments);
                $account = Account::for($channel->key()) ?? abort(404);

                try {
                    $outcome = $channel->send($account, Composer::test($channel));
                } catch (ShareException $e) {
                    if ($e->reconnect) {
                        $account->needsReconnect($e->getMessage());
                    }

                    Notification::make()->title($t('test.failed'))->body(e($e->getMessage()))->danger()->persistent()->send();

                    return;
                } catch (Throwable $e) {
                    Notification::make()->title($t('test.failed'))->body($t('errors.unexpected', ['type' => class_basename($e)]))->danger()->persistent()->send();

                    return;
                }

                $account->healthy();
                $link = $outcome->url !== null && preg_match('~^https?://[^\s<>"\']+$~i', $outcome->url) ? $outcome->url : null;

                Notification::make()->title($t('test.ok', ['network' => $channel->label()]))->body($link !== null ? e($link) : null)->success()->send();
            });
    }

    public function disconnectAction(): Action
    {
        $t = fn (string $key, array $replace = []) => __('qalam-social-share::auto.'.$key, $replace);

        return Action::make('disconnect')
            ->label($t('disconnect'))
            ->icon('heroicon-o-link-slash')
            ->color('danger')
            ->size('sm')
            ->requiresConfirmation()
            ->modalDescription($t('disconnect_confirm'))
            ->action(function (array $arguments) use ($t) {
                abort_unless(static::canAccess(), 403);

                $channel = static::channel($arguments);
                Account::query()->where('network', $channel->key())->delete();
                Share::query()->where('network', $channel->key())->where('status', Share::PENDING)->update(['status' => Share::SKIPPED, 'error' => $t('errors.not_connected')]);

                Notification::make()->title($t('disconnected', ['network' => $channel->label()]))->success()->send();
            });
    }

    public function table(Table $table): Table
    {
        $t = fn (string $key, array $replace = []) => __('qalam-social-share::auto.'.$key, $replace);
        $statuses = collect([Share::PENDING, Share::SENDING, Share::SENT, Share::FAILED, Share::SKIPPED])->mapWithKeys(fn ($s) => [$s => $t('status.'.$s)])->all();

        return $table
            ->query(Share::query()->with('post:id,title,type,deleted_at'))
            ->defaultSort('id', 'desc')
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->heading($t('recent'))
            ->emptyStateHeading($t('recent_none'))
            ->columns([
                TextColumn::make('created_at')->label($t('columns.time'))->dateTime()->sortable(),
                TextColumn::make('post.title')->label($t('columns.post'))->limit(50)->placeholder('—'),
                TextColumn::make('network')->label($t('columns.network'))->formatStateUsing(fn (string $state) => Channels::get($state)?->label() ?? $state),
                TextColumn::make('origin')->label($t('columns.origin'))->formatStateUsing(fn (string $state) => $t('origin.'.$state))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label($t('columns.status'))->badge()
                    ->formatStateUsing(fn (string $state) => $t('status.'.$state))
                    ->color(fn (string $state) => match ($state) { Share::SENT => 'success', Share::FAILED => 'danger', Share::SKIPPED => 'gray', Share::SENDING => 'info', default => 'warning' }),
                TextColumn::make('error')->label($t('columns.reason'))->limit(70)->wrap()->placeholder('—'),
                TextColumn::make('due_at')->label($t('columns.due'))->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('columns.status'))->options($statuses),
                SelectFilter::make('network')->label($t('columns.network'))->options(collect(Channels::all())->map(fn (Channel $c) => $c->label())->all()),
            ])
            ->recordActions([
                Action::make('open')->label($t('panel.view'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->visible(fn (Share $record) => $record->status === Share::SENT && $record->link() !== null)
                    ->url(fn (Share $record) => $record->link(), shouldOpenInNewTab: true),
                Action::make('retry')->label($t('retry'))->icon('heroicon-o-arrow-path')
                    ->visible(fn (Share $record) => $record->status === Share::FAILED && ! config('qalam.demo.enabled'))
                    ->action(function (Share $record) use ($t) {
                        static::guard();

                        Outbox::retry($record)
                            ? Notification::make()->title($t('retry_queued'))->success()->send()
                            : Notification::make()->title($t('retry_none'))->warning()->send();
                    }),
            ]);
    }

    public function getViewData(): array
    {
        $accounts = Outbox::accounts();

        return [
            'demo' => (bool) config('qalam.demo.enabled'),
            'scheduler' => SchedulerHeartbeat::healthy(),
            'networks' => collect(Channels::all())->map(fn (Channel $channel) => [
                'key' => $channel->key(),
                'label' => $channel->label(),
                'account' => $accounts->get($channel->key()),
            ])->values()->all(),
        ];
    }
}
