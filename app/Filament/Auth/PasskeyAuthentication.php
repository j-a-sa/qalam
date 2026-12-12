<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use App\Core\Security\PasskeyException;
use App\Core\Security\Passkeys;
use App\Filament\Pages\AccountSecurity;
use App\Models\User;
use Closure;
use Filament\Auth\MultiFactor\Contracts\MultiFactorAuthenticationProvider;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\HtmlString;

/** A passkey as the second step after a password. Passkeys are added and removed on the account security page. */
class PasskeyAuthentication implements MultiFactorAuthenticationProvider
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function isEnabled(Authenticatable $user): bool
    {
        return $user instanceof User && Passkeys::has($user);
    }

    public function getId(): string
    {
        return 'passkey';
    }

    public function getLoginFormLabel(): string
    {
        return __('security.passkeys.challenge_label');
    }

    public function getManagementSchemaComponents(): array
    {
        $user = auth()->user();
        $enabled = $user && $this->isEnabled($user);

        return [
            Text::make(new HtmlString(e(__('security.passkeys.profile_help')).' <a class="fi-link" href="'.e(AccountSecurity::getUrl()).'">'.e(__('security.page.title')).'</a>')),
            Text::make($enabled ? __('security.passkeys.on') : __('security.passkeys.off'))->badge()->color($enabled ? 'success' : 'gray'),
        ];
    }

    public function getChallengeFormComponents(Authenticatable $user): array
    {
        return [
            View::make('admin.passkeys.challenge'),
            Hidden::make('assertion')
                ->extraAttributes(['data-qalam-passkey-input' => true])
                ->required(fn (Get $get): bool => blank($get('recoveryCode')))
                ->validationMessages(['required' => __('security.passkeys.press_button')])
                ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($user, $get): void {
                    if (blank($value) && filled($get('recoveryCode'))) {
                        return;
                    }

                    $response = is_string($value) ? json_decode($value, true) : null;

                    try {
                        if (! is_array($response) || ! $user instanceof User) {
                            throw new PasskeyException(__('security.passkeys.failed'));
                        }

                        Passkeys::verify($response, $user);
                    } catch (PasskeyException $e) {
                        $fail($e->getMessage());
                    }
                }),
            TextInput::make('recoveryCode')
                ->label(__('security.passkeys.recovery_code'))
                ->helperText(__('security.passkeys.recovery_code_help'))
                ->password()
                ->autocomplete('one-time-code')
                ->visible(fn (): bool => $user instanceof User && Passkeys::hasRecoveryCodes($user))
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                    if (blank($value)) {
                        return;
                    }

                    if (! $user instanceof User || ! is_string($value) || ! Passkeys::useRecoveryCode($user, $value)) {
                        $fail(__('security.passkeys.recovery_code_invalid'));
                    }
                }),
        ];
    }
}
