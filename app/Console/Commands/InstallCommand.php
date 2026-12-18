<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Security\PasswordPolicy;
use App\Core\Settings\Settings;
use App\Core\System\InstallId;
use App\Installer\DatabaseConfigurator;
use App\Installer\EnvironmentWriter;
use App\Installer\Installer;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class InstallCommand extends Command
{
    protected $signature = 'qalam:install
        {--db-driver=mysql : mysql or sqlite}
        {--db-host=localhost}
        {--db-port=3306}
        {--db-name= : Database name (or the SQLite file name)}
        {--db-user=}
        {--db-password= : Prefer the QALAM_INSTALL_DB_PASSWORD environment variable}
        {--url= : Full site address, for example https://example.com}
        {--title= : Site name}
        {--locale=ar : Default language}
        {--admin-name=}
        {--admin-email=}
        {--admin-password= : Prefer the QALAM_INSTALL_ADMIN_PASSWORD environment variable}
        {--json : Print the result as JSON}';

    protected $description = 'Install Qalam without the browser wizard (for hosting automation)';

    public function handle(DatabaseConfigurator $database, Settings $settings): int
    {
        if (Installer::isInstalled()) {
            return $this->finish(false, 'already_installed', 'Qalam is already installed.');
        }

        $input = [
            'driver' => (string) $this->option('db-driver'),
            'host' => (string) $this->option('db-host'),
            'port' => (int) $this->option('db-port'),
            'database' => (string) $this->option('db-name'),
            'username' => (string) $this->option('db-user'),
            'password' => (string) ($this->option('db-password') ?? getenv('QALAM_INSTALL_DB_PASSWORD') ?: ''),
            'site_url' => rtrim((string) $this->option('url'), '/'),
            'site_title' => (string) $this->option('title'),
            'default_locale' => (string) $this->option('locale'),
            'admin_name' => (string) $this->option('admin-name'),
            'admin_email' => mb_strtolower((string) $this->option('admin-email')),
            'admin_password' => (string) ($this->option('admin-password') ?? getenv('QALAM_INSTALL_ADMIN_PASSWORD') ?: ''),
        ];

        $validator = Validator::make($input, [
            'driver' => ['required', Rule::in(['mysql', 'sqlite'])],
            'host' => ['exclude_unless:driver,mysql', 'required', 'string', 'max:255'],
            'port' => ['exclude_unless:driver,mysql', 'required', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9_\-.]+$/'],
            'username' => ['exclude_unless:driver,mysql', 'required', 'string', 'max:128'],
            'site_url' => ['required', 'url:http,https', 'max:255'],
            'site_title' => ['required', 'string', 'max:120'],
            'default_locale' => ['required', Rule::in(array_keys(config('qalam.locales')))],
            'admin_name' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'email', 'max:190'],
            'admin_password' => ['required', PasswordPolicy::install()],
        ]);

        if ($validator->fails()) {
            return $this->finish(false, 'validation', implode(' ', $validator->errors()->all()));
        }

        $db = array_intersect_key($input, array_flip(['driver', 'host', 'port', 'database', 'username', 'password']));

        if ($db['driver'] === 'sqlite') {
            $db['database'] = database_path(basename($db['database'], '.sqlite').'.sqlite');
        }

        if ($error = $database->test($db)) {
            return $this->finish(false, 'database', 'Database connection failed: '.$error);
        }

        try {
            (new EnvironmentWriter)->set($database->envValues($db));
            $database->apply($db);
            $database->migrate();
        } catch (Throwable $e) {
            report($e);

            return $this->finish(false, 'database', 'Database setup failed: '.$e->getMessage());
        }

        if (User::query()->where('email', $input['admin_email'])->exists()) {
            return $this->finish(false, 'admin_exists', __('installer.site.email_taken'));
        }

        Installer::markInProgress();

        (new EnvironmentWriter)->set(['APP_URL' => $input['site_url'], 'APP_LOCALE' => $input['default_locale']]);
        config(['app.url' => $input['site_url'], 'app.locale' => $input['default_locale']]);
        URL::forceRootUrl($input['site_url']);
        app()->setLocale($input['default_locale']);

        $admin = (new User(['email' => $input['admin_email']]))->forceFill([
            'name' => $input['admin_name'],
            'password' => $input['admin_password'],
            'locale' => $input['default_locale'],
            'email_verified_at' => now(),
        ]);
        $admin->save();
        $admin->syncRoles(['admin']);

        $settings->setMany([
            'general.site_title' => $input['site_title'],
            'general.default_locale' => $input['default_locale'],
            'general.admin_email' => $input['admin_email'],
            'datetime.timezone' => 'Asia/Riyadh',
        ]);

        Installer::createDefaultMenu($input['default_locale']);

        app(InstallId::class)->get();

        (new EnvironmentWriter)->set(['QUEUE_CONNECTION' => 'database', 'APP_ENV' => 'production', 'APP_DEBUG' => false]);
        Installer::markInstalled();
        Installer::activateCoreModules();

        try {
            Artisan::call('filament:assets');
        } catch (Throwable $e) {
            report($e);
        }

        return $this->finish(true, 'installed', 'Qalam is installed.', [
            'admin_url' => $input['site_url'].'/admin',
        ]);
    }

    private function finish(bool $ok, string $code, string $message, array $extra = []): int
    {
        if ($this->option('json')) {
            $this->line(json_encode(['ok' => $ok, 'code' => $code, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } elseif ($ok) {
            $this->components->info($message);

            foreach ($extra as $key => $value) {
                $this->components->twoColumnDetail($key, is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value);
            }
        } else {
            $this->components->error($message);
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
