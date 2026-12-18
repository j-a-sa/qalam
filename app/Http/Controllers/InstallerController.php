<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Security\PasswordPolicy;
use App\Core\Settings\Settings;
use App\Core\System\InstallId;
use App\Installer\DatabaseConfigurator;
use App\Installer\EnvironmentWriter;
use App\Installer\Installer;
use App\Installer\RequirementsChecker;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class InstallerController extends Controller
{
    private const STEP_REQUIREMENTS = 1;

    private const STEP_DATABASE = 2;

    private const STEP_SITE = 3;

    public function __construct(
        private readonly RequirementsChecker $requirements,
        private readonly DatabaseConfigurator $database,
    ) {}

    public function welcome(): View
    {
        return view('installer.welcome', ['step' => 0]);
    }

    public function requirements(Request $request): View
    {
        $items = $this->requirements->check();
        $passes = collect($items)->every(fn (array $item) => $item['ok']);

        if ($passes) {
            $this->reach($request, self::STEP_REQUIREMENTS);
        }

        return view('installer.requirements', [
            'step' => 1,
            'groups' => collect($items)->groupBy('group'),
            'passes' => $passes,
        ]);
    }

    public function database(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard($request, self::STEP_REQUIREMENTS)) {
            return $redirect;
        }

        return view('installer.database', ['step' => 2]);
    }

    public function saveDatabase(Request $request): RedirectResponse
    {
        if ($redirect = $this->guard($request, self::STEP_REQUIREMENTS)) {
            return $redirect;
        }

        $data = $request->validate([
            'driver' => ['required', Rule::in(['mysql', 'sqlite'])],
            'host' => ['exclude_unless:driver,mysql', 'required', 'string', 'max:255'],
            'port' => ['exclude_unless:driver,mysql', 'required', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9_\-.]+$/'],
            'username' => ['exclude_unless:driver,mysql', 'required', 'string', 'max:128'],
            'password' => ['exclude_unless:driver,mysql', 'nullable', 'string', 'max:255'],
        ], [
            'database.regex' => __('installer.database.name_invalid'),
        ], [
            'driver' => __('installer.database.driver'),
            'host' => __('installer.database.host'),
            'port' => __('installer.database.port'),
            'database' => __('installer.database.name'),
            'username' => __('installer.database.username'),
            'password' => __('installer.database.password'),
        ]);

        if ($data['driver'] === 'sqlite') {
            $data['database'] = database_path(basename($data['database'], '.sqlite').'.sqlite');
        } else {
            $data['password'] ??= '';
        }

        if ($error = $this->database->test($data)) {
            return back()->withInput($request->except('password'))->withErrors(['database' => __('installer.database.failed', ['error' => $error])]);
        }

        try {
            (new EnvironmentWriter)->set($this->database->envValues($data));
            $this->database->apply($data);
            $this->database->migrate();
        } catch (Throwable $e) {
            report($e);

            return back()->withInput($request->except('password'))->withErrors(['database' => __('installer.database.failed', ['error' => $e->getMessage()])]);
        }

        $this->reach($request, self::STEP_DATABASE);

        return redirect()->route('installer.site');
    }

    public function site(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard($request, self::STEP_DATABASE)) {
            return $redirect;
        }

        return view('installer.site', [
            'step' => 3,
            'defaultUrl' => $request->getSchemeAndHttpHost().$request->getBasePath(),
        ]);
    }

    public function saveSite(Request $request, Settings $settings, InstallId $installId): RedirectResponse
    {
        if ($redirect = $this->guard($request, self::STEP_DATABASE)) {
            return $redirect;
        }

        $data = $request->validate([
            'site_title' => ['required', 'string', 'max:120'],
            'site_url' => ['required', 'url:http,https', 'max:255'],
            'default_locale' => ['required', Rule::in(array_keys(config('qalam.locales')))],
            'admin_name' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'email', 'max:190'],
            'admin_password' => ['required', 'confirmed', PasswordPolicy::install()],
        ], [], [
            'site_title' => __('installer.site.title'),
            'site_url' => __('installer.site.url'),
            'default_locale' => __('installer.site.default_locale'),
            'admin_name' => __('installer.site.admin_name'),
            'admin_email' => __('installer.site.admin_email'),
            'admin_password' => __('installer.site.admin_password'),
        ]);

        $url = rtrim($data['site_url'], '/');
        $email = mb_strtolower($data['admin_email']);

        // Never take over an account that already exists. Only the administrator this same wizard
        // session created may be updated (the visitor went back and changed the form).
        $user = User::query()->where('email', $email)->first();

        if ($user && $user->getKey() !== $request->session()->get('installer.admin_id')) {
            return back()->withInput($request->except('admin_password', 'admin_password_confirmation'))
                ->withErrors(['admin_email' => __('installer.site.email_taken')]);
        }

        $request->session()->put('installer.owner', Installer::markInProgress());

        (new EnvironmentWriter)->set([
            'APP_URL' => $url,
            'APP_LOCALE' => $data['default_locale'],
        ]);

        config(['app.url' => $url, 'app.locale' => $data['default_locale']]);
        URL::forceRootUrl($url);

        $user ??= new User(['email' => $email]);
        $user->forceFill([
            'name' => $data['admin_name'],
            'password' => $data['admin_password'],
            'locale' => app()->getLocale(),
            'email_verified_at' => now(),
        ])->save();

        $user->syncRoles(['admin']);
        $request->session()->put('installer.admin_id', $user->getKey());

        $settings->setMany([
            'general.site_title' => $data['site_title'],
            'general.default_locale' => $data['default_locale'],
            'general.admin_email' => $email,
            'datetime.timezone' => 'Asia/Riyadh',
        ]);

        Installer::createDefaultMenu($data['default_locale']);

        $installId->get();

        $this->reach($request, self::STEP_SITE);
        $this->finish($request);

        return redirect()->route('installer.done');
    }

    public function done(): View|RedirectResponse
    {
        if (! Installer::isInstalled()) {
            return redirect()->route('installer.welcome');
        }

        return view('installer.done', ['step' => 4, 'adminUrl' => url('/admin')]);
    }

    private function finish(Request $request): void
    {
        (new EnvironmentWriter)->set([
            'QUEUE_CONNECTION' => 'database',
            'APP_ENV' => 'production',
            'APP_DEBUG' => false,
        ]);

        Installer::markInstalled();
        Installer::activateCoreModules();

        try {
            Artisan::call('filament:assets');
        } catch (Throwable $e) {
            report($e);
        }

        $locale = $request->session()->get('installer.locale');
        $request->session()->forget('installer');
        $request->session()->put('installer.locale', $locale);
    }

    private function reach(Request $request, int $step): void
    {
        $request->session()->put('installer.step', max($step, (int) $request->session()->get('installer.step', 0)));
    }

    private function guard(Request $request, int $required): ?RedirectResponse
    {
        if ((int) $request->session()->get('installer.step', 0) >= $required) {
            return null;
        }

        return redirect()->route('installer.requirements');
    }
}
