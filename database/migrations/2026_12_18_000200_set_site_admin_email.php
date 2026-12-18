<?php

use App\Core\Settings\Settings;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('model_has_roles')) {
            return;
        }

        $settings = app(Settings::class);

        if (filled($settings->get('general.admin_email'))) {
            return;
        }

        $email = DB::table('users')
            ->join('model_has_roles', fn ($join) => $join->on('model_has_roles.model_id', '=', 'users.id')->where('model_has_roles.model_type', User::class))
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'admin')
            ->orderBy('users.id')
            ->value('users.email');

        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $settings->set('general.admin_email', $email);
        }
    }

    public function down(): void {}
};
