<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Models\User;
use Spatie\Permission\Models\Role;

class UserRoleCommand extends QalamCommand
{
    protected $signature = 'qalam:user:role {email} {role? : The new role; leave out to show the current roles}';

    protected $description = 'Show or change the role of a user';

    protected function perform(): int
    {
        $user = User::query()->where('email', (string) $this->argument('email'))->first();

        if (! $user) {
            return $this->failure($this->t('user.not_found', ['email' => $this->argument('email')]));
        }

        $role = $this->argument('role');
        $current = $user->getRoleNames()->all();

        if ($role === null) {
            return $this->success($this->t('user.roles', ['email' => $user->email, 'roles' => implode(', ', $current) ?: '-']), ['email' => $user->email, 'roles' => $current]);
        }

        if (! Role::query()->where('name', $role)->exists()) {
            return $this->failure($this->t('user.unknown_role', ['role' => $role, 'roles' => implode(', ', Role::query()->pluck('name')->all())]));
        }

        if (in_array('admin', $current, true) && $role !== 'admin' && User::role('admin')->count() <= 1) {
            return $this->failure($this->t('user.last_admin'));
        }

        $user->syncRoles([$role]);

        return $this->success($this->t('user.role_changed', ['email' => $user->email, 'role' => $role]), ['email' => $user->email, 'roles' => [$role]]);
    }
}
