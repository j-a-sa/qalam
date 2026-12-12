<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Models\User;
use App\Plugins\Hooks;

class UserResetTwoFactorCommand extends QalamCommand
{
    protected $signature = 'qalam:user:reset-2fa {email} {--force : Do not ask for confirmation}';

    protected $description = 'Turn off two-factor sign-in for a user who lost their device';

    protected function perform(): int
    {
        $user = User::query()->where('email', (string) $this->argument('email'))->first();

        if (! $user) {
            return $this->failure($this->t('user.not_found', ['email' => $this->argument('email')]));
        }

        if (! $this->confirmed($this->t('user.confirm_reset_2fa', ['email' => $user->email]))) {
            return $this->failure($this->t('common.cancelled'));
        }

        $user->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null, 'passkey_recovery_codes' => null])->save();
        \App\Models\Passkey::query()->where('user_id', $user->getKey())->delete();
        Hooks::doAction('user.two_factor.reset', $user);

        return $this->success($this->t('user.reset_2fa', ['email' => $user->email]), ['email' => $user->email]);
    }
}
