<?php

declare(strict_types=1);

namespace App\Filament\Pages\Security;

use App\Core\Security\CspReports;
use App\Core\Security\SecurityConfig;
use App\Filament\Concerns\InAdminHub;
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
use UnitEnum;

class SecuritySettings extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'security';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?int $navigationSort = 74;

    protected string $view = 'admin.security.settings';

    public ?array $data = [];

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
        return __('security.settings.title');
    }

    public function getTitle(): string
    {
        return __('security.settings.title');
    }

    public function getSubheading(): ?string
    {
        return __('security.settings.lead');
    }

    public function mount(): void
    {
        $this->form->fill(SecurityConfig::get());
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('security.settings.'.$key);
        $ltr = ['dir' => 'ltr'];

        return $schema
            ->statePath('data')
            ->components([
                Section::make($t('login'))->description($t('login_help'))->columns(3)->schema([
                    TextInput::make('max_attempts')->label($t('max_attempts'))->numeric()->integer()->minValue(2)->maxValue(50)->required(),
                    TextInput::make('window_minutes')->label($t('window_minutes'))->numeric()->integer()->minValue(1)->maxValue(1440)->required(),
                    TextInput::make('lockout_minutes')->label($t('lockout_minutes'))->numeric()->integer()->minValue(1)->maxValue(1440)->required(),
                    Toggle::make('notify_lockout')->label($t('notify_lockout'))->columnSpanFull(),
                    TextInput::make('notify_email')->label($t('notify_email'))->helperText($t('notify_email_help'))->email()->maxLength(190)
                        ->extraInputAttributes($ltr)->visible(fn (Get $get) => (bool) $get('notify_lockout'))->columnSpanFull(),
                    Toggle::make('new_device_mail')->label($t('new_device_mail'))->columnSpanFull(),
                ]),
                Section::make($t('mfa'))->schema([
                    CheckboxList::make('mfa_roles')->label($t('mfa_roles'))->helperText($t('mfa_roles_help'))
                        ->options(collect(config('qalam.roles'))->mapWithKeys(fn (string $role) => [$role => __('admin.roles.'.$role)])->all())->columns(3),
                    Toggle::make('passkeys')->label($t('passkeys'))->helperText($t('passkeys_help')),
                ]),
                Section::make($t('passwords'))->schema([
                    TextInput::make('password_min')->label($t('password_min'))->numeric()->integer()->minValue(8)->maxValue(64)->required(),
                    Toggle::make('password_pwned')->label($t('password_pwned'))->helperText($t('password_pwned_help')),
                ]),
                Section::make($t('https'))->columns(2)->schema([
                    Toggle::make('force_https')->label($t('force_https'))->helperText($t('force_https_help'))->columnSpanFull(),
                    Toggle::make('hsts')->label($t('hsts'))->helperText($t('hsts_help'))->live()->columnSpanFull(),
                    TextInput::make('hsts_max_age')->label($t('hsts_max_age'))->numeric()->integer()->minValue(300)->maxValue(63072000)
                        ->visible(fn (Get $get) => (bool) $get('hsts')),
                    Toggle::make('hsts_subdomains')->label($t('hsts_subdomains'))->visible(fn (Get $get) => (bool) $get('hsts'))->live(),
                    Toggle::make('hsts_preload')->label($t('hsts_preload'))->helperText($t('hsts_preload_help'))
                        ->visible(fn (Get $get) => (bool) $get('hsts') && (bool) $get('hsts_subdomains')),
                ]),
                Section::make($t('headers'))->schema([
                    Radio::make('frame')->label($t('frame'))->inline()->options(['SAMEORIGIN' => $t('frame_sameorigin'), 'DENY' => $t('frame_deny')]),
                    Radio::make('csp')->label($t('csp'))->helperText($t('csp_help'))->inline()
                        ->options(['off' => $t('csp_off'), 'report' => $t('csp_report'), 'enforce' => $t('csp_enforce')]),
                    Textarea::make('csp_extra')->label($t('csp_extra'))->helperText($t('csp_extra_help'))->rows(2)->maxLength(2000)->extraInputAttributes($ltr),
                    TextInput::make('permissions_policy')->label($t('permissions_policy'))->helperText($t('permissions_policy_help'))->maxLength(1000)->extraInputAttributes($ltr),
                ]),
                Section::make($t('audit'))->columns(2)->schema([
                    TextInput::make('audit_days')->label($t('audit_days'))->helperText($t('audit_days_help'))->numeric()->integer()->minValue(0)->maxValue(3650)->required(),
                    Toggle::make('integrity')->label($t('integrity'))->helperText($t('integrity_help')),
                ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        SecurityConfig::save($this->form->getState());
        $this->form->fill(SecurityConfig::get());

        Notification::make()->title(__('security.settings.saved'))->success()->send();
    }

    public function clearReports(): void
    {
        abort_unless(static::canAccess(), 403);

        CspReports::clear();

        Notification::make()->title(__('security.csp.cleared'))->success()->send();
    }

    protected function getViewData(): array
    {
        return ['reports' => array_values(CspReports::all())];
    }
}
