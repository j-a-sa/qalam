<?php

declare(strict_types=1);

namespace App\Core\Security;

use Illuminate\Validation\Rules\Password;
use Throwable;

/** The site's password rule: a minimum length, letters and digits, and an optional breach check. */
final class PasswordPolicy
{
    public static function rule(): Password
    {
        try {
            $config = SecurityConfig::get();
        } catch (Throwable) {
            $config = SecurityConfig::defaults();
        }

        $rule = Password::min((int) $config['password_min'])->max(200)->letters()->numbers();

        return $config['password_pwned'] && ! app()->runningUnitTests() ? $rule->uncompromised() : $rule;
    }

    public static function install(): Password
    {
        return Password::min((int) SecurityConfig::defaults()['password_min'])->max(200)->letters()->numbers();
    }
}
