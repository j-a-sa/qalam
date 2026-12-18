<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use App\Core\Users\Registration;
use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Contracts\Support\Htmlable;

/** The sign-in page offers "create an account" only while Settings > Sign-up allows it. */
class Login extends BaseLogin
{
    public function getSubheading(): string|Htmlable|null
    {
        if (blank($this->userUndertakingMultiFactorAuthentication) && ! (Registration::enabled() && Registration::defaultRole() !== null)) {
            return null;
        }

        return parent::getSubheading();
    }
}
