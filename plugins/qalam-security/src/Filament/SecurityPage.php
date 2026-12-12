<?php

namespace QalamSecurity\Filament;

use App\Core\Cache\PageCache;
use App\Filament\Concerns\InAdminHub;
use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Mail;
use QalamSecurity\Config;
use QalamSecurity\Http\LoginGate;
use UnitEnum;

class SecurityPage extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'qalam-security';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?int $navigationSort = 74;

    protected string $view = 'qalam-security::page';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-security::messages.nav');
    }

    public function getTitle(): string
    {
        return __('qalam-security::messages.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill(Config::get());
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-security::messages.'.$key);

        return $schema
            ->statePath('data')
            ->components([
                Section::make($t('login_url'))->description($t('login_url_help'))->visible(fn () => ! config('qalam.demo.enabled'))->schema([
                    TextInput::make('login_slug')
                        ->label($t('login_slug'))
                        ->prefix(url('/').'/')
                        ->maxLength(40)
                        ->extraInputAttributes(['dir' => 'ltr'])
                        ->dehydrateStateUsing(fn (?string $state) => mb_strtolower(trim((string) $state, " /")))
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) use ($t) {
                            $reason = LoginGate::invalid(mb_strtolower(trim((string) $value, " /")));

                            if ($reason !== null) {
                                $fail($t($reason));
                            }
                        })
                        ->helperText(fn (Get $get) => filled($get('login_slug')) ? $t('login_slug_on') : $t('login_slug_off')),
                ]),
                Section::make($t('blocking'))->description($t('blocking_help'))->columns(2)->visible(fn () => ! config('qalam.demo.enabled'))->schema([
                    Textarea::make('blocked_ips')->label($t('blocked_ips'))->helperText($t('blocked_ips_help'))->rows(4)->maxLength(20000)
                        ->extraInputAttributes(['dir' => 'ltr', 'style' => 'font-family:monospace'])
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) use ($t) {
                            $lines = array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $value) ?: []));

                            if (count(array_unique($lines)) !== count(\QalamSecurity\Blocker::ips($lines))) {
                                $fail($t('blocked_ips_invalid'));
                            }
                        }),
                    \Filament\Forms\Components\TagsInput::make('blocked_countries')->label($t('blocked_countries'))->helperText($t('blocked_countries_help'))
                        ->splitKeys([',', ' '])->placeholder('CN')
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) use ($t) {
                            if (count((array) $value) !== count(\QalamSecurity\Blocker::countries((array) $value))) {
                                $fail($t('blocked_countries_invalid'));
                            }
                        }),
                ]),
                Section::make($t('firewall'))->description($t('firewall_help'))->columns(2)->schema([
                    Radio::make('firewall')->label($t('firewall_mode'))->options(['block' => $t('firewall_block'), 'log' => $t('firewall_log'), 'off' => $t('firewall_off')])->inline()->live()->columnSpanFull(),
                    Toggle::make('firewall_ban')->label($t('firewall_ban'))->helperText($t('firewall_ban_help'))->visible(fn (Get $get) => $get('firewall') === 'block'),
                ]),
                Section::make($t('malware'))->description($t('malware_help'))->schema([
                    Toggle::make('malware')->label($t('malware_daily')),
                    \Filament\Forms\Components\Placeholder::make('malware_status')->hiddenLabel()->content(fn () => new \Illuminate\Support\HtmlString(self::malwareStatus())),
                ]),
                Section::make($t('integrity'))->description($t('integrity_help'))->schema([
                    Toggle::make('integrity')->label($t('integrity_daily')),
                    \Filament\Forms\Components\Placeholder::make('integrity_status')->hiddenLabel()->content(fn () => new \Illuminate\Support\HtmlString(self::integrityStatus())),
                ]),
                Section::make($t('headers'))->schema([
                    Toggle::make('hide_powered_by')->label($t('hide_powered_by')),
                ]),
                Section::make($t('traffic'))->description($t('traffic_help'))->columns(3)->schema([
                    Toggle::make('live_traffic')->label($t('live_traffic')),
                    Toggle::make('anonymize_ip')->label($t('anonymize_ip'))->helperText($t('anonymize_ip_help')),
                    TextInput::make('traffic_days')->label($t('traffic_days'))->numeric()->integer()->minValue(1)->maxValue(30)->required(),
                ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $before = (string) Config::get()['login_slug'];

        if (config('qalam.demo.enabled')) {
            unset($state['login_slug'], $state['blocked_ips'], $state['blocked_countries']);
        } else {
            $state['blocked_ips'] = implode("\n", \QalamSecurity\Blocker::ips((string) ($state['blocked_ips'] ?? '')));
            $state['blocked_countries'] = \QalamSecurity\Blocker::countries((array) ($state['blocked_countries'] ?? []));

            if (\QalamSecurity\Blocker::reason(request(), array_replace(Config::get(), $state)) !== null) {
                Notification::make()->title(__('qalam-security::messages.blocking_self'))->danger()->persistent()->send();

                return;
            }
        }

        Config::save($state);
        $after = (string) Config::get()['login_slug'];

        if ($after !== $before) {
            $this->announceLoginUrl($after);
        }
        app(PageCache::class)->flush();

        Notification::make()->title(__('qalam-security::messages.saved'))->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('checkFiles')->label(__('qalam-security::messages.integrity_check_now'))->icon('heroicon-o-magnifying-glass')->color('gray')
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    $result = \QalamSecurity\Integrity::check(false);
                    $problems = count($result['changed']) + count($result['added']) + count($result['removed']);
                    Notification::make()->title($problems === 0 ? __('qalam-security::messages.integrity_clean') : __('qalam-security::messages.integrity_found', ['count' => $problems]))
                        ->{$problems === 0 ? 'success' : 'warning'}()->send();
                }),
            \Filament\Actions\Action::make('scanMalware')->label(__('qalam-security::messages.malware_scan_now'))->icon('heroicon-o-bug-ant')->color('gray')
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    $result = \QalamSecurity\Malware::scan(false);
                    Notification::make()->title($result['total'] === 0 ? __('qalam-security::messages.malware_clean', ['files' => $result['files']]) : __('qalam-security::messages.malware_found', ['count' => $result['total']]))
                        ->{$result['total'] === 0 ? 'success' : 'danger'}()->send();
                }),
            \Filament\Actions\Action::make('acceptFiles')->label(__('qalam-security::messages.integrity_accept'))->icon('heroicon-o-check-badge')->color('gray')
                ->requiresConfirmation()->modalDescription(__('qalam-security::messages.integrity_accept_help'))
                ->visible(fn () => \QalamSecurity\Integrity::problems(\QalamSecurity\Integrity::last()) > 0)
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    \QalamSecurity\Integrity::accept();
                    Notification::make()->title(__('qalam-security::messages.integrity_accepted'))->success()->send();
                }),
        ];
    }

    private static function malwareStatus(): string
    {
        $state = \QalamSecurity\Malware::last();

        if (! isset($state['scanned_at'])) {
            return e(__('qalam-security::messages.malware_never'));
        }

        $html = '<p>'.e(__('qalam-security::messages.malware_last', ['date' => qalam_date(\Illuminate\Support\Carbon::parse($state['scanned_at']), true), 'files' => (int) ($state['files'] ?? 0)])).'</p>';

        if ((int) ($state['total'] ?? 0) === 0) {
            return $html.'<p style="color:#15803d">'.e(__('qalam-security::messages.malware_clean', ['files' => (int) ($state['files'] ?? 0)])).'</p>';
        }

        return $html.'<p style="margin-top:.6rem;font-weight:600;color:#b91c1c">'.e(__('qalam-security::messages.malware_found', ['count' => (int) $state['total']])).'</p><ul dir="ltr" style="font-family:monospace;font-size:.85rem;list-style:disc;padding-inline-start:1.2rem;max-height:14rem;overflow:auto">'
            .implode('', array_map(fn ($f) => '<li>'.e((string) ($f['path'] ?? '')).' — <span dir="auto">'.e(__('qalam-security::messages.malware_'.($f['signature'] ?? 'unknown'))).'</span></li>', (array) ($state['findings'] ?? []))).'</ul>';
    }

    private static function integrityStatus(): string
    {
        $state = \QalamSecurity\Integrity::last();

        if (! isset($state['checked_at'])) {
            return e(__('qalam-security::messages.integrity_never'));
        }

        $html = '<p>'.e(__('qalam-security::messages.integrity_last', ['date' => qalam_date(\Illuminate\Support\Carbon::parse($state['checked_at']), true)])).'</p>';

        if (\QalamSecurity\Integrity::problems($state) === 0) {
            return $html.'<p style="color:#15803d">'.e(__('qalam-security::messages.integrity_clean')).'</p>';
        }

        foreach (['changed', 'added', 'removed'] as $kind) {
            $paths = (array) ($state[$kind] ?? []);

            if ($paths !== []) {
                $html .= '<p style="margin-top:.6rem;font-weight:600;color:#b91c1c">'.e(__('qalam-security::messages.integrity_'.$kind)).' ('.(int) ($state['counts'][$kind] ?? count($paths)).')</p><ul dir="ltr" style="font-family:monospace;font-size:.85rem;list-style:disc;padding-inline-start:1.2rem;max-height:14rem;overflow:auto">'
                    .implode('', array_map(fn ($p) => '<li>'.e((string) $p).'</li>', $paths)).'</ul>';
            }
        }

        return $html;
    }

    /** Every administrator learns the new address, so nobody is locked out when it changes. */
    private function announceLoginUrl(string $slug): void
    {
        $to = User::role('admin')->pluck('email')->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->values()->all();
        $body = $slug === ''
            ? __('qalam-security::messages.login_url_mail_off', ['url' => url('/admin'), 'site' => url('/')])
            : __('qalam-security::messages.login_url_mail', ['url' => LoginGate::url($slug), 'site' => url('/')]);

        if ($slug !== '') {
            Notification::make()->title(__('qalam-security::messages.login_url_saved', ['url' => LoginGate::url($slug)]))->warning()->persistent()->send();
        }

        if ($to === []) {
            return;
        }

        try {
            Mail::raw($body, fn ($message) => $message->to($to)->subject(__('qalam-security::messages.login_url_subject')));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
