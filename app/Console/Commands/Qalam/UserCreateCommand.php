<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use RuntimeException;
use Spatie\Permission\Models\Role;

class UserCreateCommand extends QalamCommand
{
    protected $signature = 'qalam:user:create {email} {--name= : Display name} {--role=author : Role name} {--password= : Password (asked for when left out; generated with --no-interaction)}';

    protected $description = 'Create a user account';

    protected function perform(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $role = (string) $this->option('role');
        $password = $this->option('password');
        $generated = false;

        if (! Role::query()->where('name', $role)->exists()) {
            return $this->failure($this->t('user.unknown_role', ['role' => $role, 'roles' => implode(', ', Role::query()->pluck('name')->all())]));
        }

        if ($password === null && $this->input->isInteractive() && ! $this->json()) {
            $password = $this->secret($this->t('user.password_prompt'));
        }

        if ($password === null || $password === '') {
            $password = Str::password(20);
            $generated = true;
        }

        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            ['email' => ['required', 'email', 'max:190', 'unique:users,email'], 'password' => ['required', 'string', 'max:200', Password::defaults()]],
        );

        if ($validator->fails()) {
            throw new RuntimeException(implode(' ', $validator->errors()->all()));
        }

        $user = User::query()->create([
            'name' => (string) ($this->option('name') ?: Str::before($email, '@')),
            'email' => $email,
            'password' => $password,
        ]);
        $user->syncRoles([$role]);

        $data = ['id' => $user->id, 'email' => $user->email, 'role' => $role];

        if ($generated) {
            $data['password'] = $password;
        }

        return $this->success($this->t($generated ? 'user.created_generated' : 'user.created', ['email' => $email, 'role' => $role, 'password' => $password]), $data);
    }
}
