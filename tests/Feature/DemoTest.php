<?php

use App\Filament\Auth\EditProfile;
use App\Models\Category;
use App\Models\Media;
use App\Models\Menu;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('uploads');
    $this->admin = User::factory()->role('admin')->create();
});

it('fills the site with bilingual demo content, images and menus', function () {
    $this->artisan('qalam:demo', ['--force' => true])->assertSuccessful();

    $published = Post::query()->where('type', Post::TYPE_POST)->where('status', Post::PUBLISHED);

    expect((clone $published)->where('locale', 'ar')->count())->toBe(8)
        ->and((clone $published)->where('locale', 'en')->count())->toBe(4)
        ->and(Post::query()->where('status', Post::SCHEDULED)->count())->toBe(1)
        ->and(Post::query()->where('status', Post::DRAFT)->count())->toBe(1)
        ->and(Post::query()->where('type', Post::TYPE_PAGE)->count())->toBe(5)
        ->and(Media::query()->count())->toBe(10)
        ->and(Menu::query()->count())->toBe(4)
        ->and(Category::query()->where('locale', 'ar')->count())->toBe(5);

    $media = Media::query()->first();
    Storage::disk('uploads')->assertExists($media->path);
    Storage::disk('uploads')->assertExists($media->variants['thumbnail']['path']);
    expect($media->altText('ar'))->not->toBe('');

    $welcome = Post::query()->where('title', 'مرحباً بك في قلم')->firstOrFail();
    expect($welcome->featured_media_id)->not->toBeNull()
        ->and($welcome->content_html)->toContain('<h2>')
        ->and($welcome->translation_group)->not->toBeNull()
        ->and(Post::query()->where('translation_group', $welcome->translation_group)->where('locale', 'en')->exists())->toBeTrue();

    $guide = Post::query()->where('title', 'كيف تكتب مقالتك الأولى')->firstOrFail();
    expect($guide->content_html)->toContain('<img')->toContain('<ol');

    $this->get('/')->assertOk()->assertSee('مرحباً بك في قلم')->assertSee('عن قلم');
    $this->get('/blog/'.$welcome->slug)->assertOk()->assertSee('لماذا قلم؟');
});

it('refuses to reset a real site unless demo mode is on or forced', function () {
    Post::factory()->published()->create(['title' => 'محتوى حقيقي']);

    $this->artisan('qalam:demo', ['--reset' => true])->assertFailed();

    expect(Post::query()->where('title', 'محتوى حقيقي')->exists())->toBeTrue();
});

it('resets visitor changes but keeps administrators', function () {
    config(['qalam.demo.enabled' => true]);
    $this->artisan('qalam:demo', ['--force' => true])->assertSuccessful();

    Post::factory()->published()->create(['title' => 'كتبها زائر']);
    $visitor = User::factory()->role('author')->create();

    $this->artisan('qalam:demo', ['--reset' => true])->assertSuccessful();

    expect(Post::query()->where('title', 'كتبها زائر')->exists())->toBeFalse()
        ->and(User::query()->whereKey($visitor->id)->exists())->toBeFalse()
        ->and(User::query()->whereKey($this->admin->id)->exists())->toBeTrue()
        ->and(Media::query()->count())->toBe(10)
        ->and(Post::query()->where('title', 'مرحباً بك في قلم')->count())->toBe(1);
});

it('creates a public editor account in demo mode that cannot open the profile page', function () {
    config(['qalam.demo.enabled' => true]);
    $this->artisan('qalam:demo', ['--force' => true])->assertSuccessful();

    $demo = User::query()->where('email', config('qalam.demo.email'))->firstOrFail();

    expect($demo->hasRole('editor'))->toBeTrue()
        ->and($demo->isDemoAccount())->toBeTrue()
        ->and($this->admin->isDemoAccount())->toBeFalse();

    $this->actingAs($demo);
    expect(EditProfile::canAccess())->toBeFalse();
    $this->get('/admin/posts')->assertOk()->assertSee(__('admin.demo.banner'));
});

it('shows the demo login on the sign-in page only in demo mode', function () {
    $this->get('/admin/login')->assertOk()->assertDontSee(config('qalam.demo.password'))->assertDontSee(config('qalam.demo.admin_password'));

    config(['qalam.demo.enabled' => true]);

    $this->get('/admin/login')->assertOk()
        ->assertSee(config('qalam.demo.email'))->assertSee(config('qalam.demo.password'))
        ->assertSee(config('qalam.demo.admin_email'))->assertSee(config('qalam.demo.admin_password'));
});

function demoAdmin(): User
{
    config(['qalam.demo.enabled' => true]);
    test()->artisan('qalam:demo', ['--force' => true])->assertSuccessful();

    return User::query()->where('email', config('qalam.demo.admin_email'))->firstOrFail();
}

it('creates a public administrator account in demo mode', function () {
    $admin = demoAdmin();

    expect($admin->hasRole('admin'))->toBeTrue()
        ->and($admin->isDemoAdmin())->toBeTrue()
        ->and($admin->isDemoAccount())->toBeTrue()
        ->and($this->admin->isDemoAdmin())->toBeFalse();

    config(['qalam.demo.enabled' => false]);
    expect($admin->fresh()->isDemoAdmin())->toBeFalse();
});

it('lets the demo administrator use every screen except core updates and the market connection', function () {
    $this->actingAs(demoAdmin());

    foreach (['/admin', '/admin/posts/create', '/admin/media', '/admin/plugins', '/admin/appearance/themes', '/admin/appearance/theme', '/admin/marketplace', '/admin/settings', '/admin/users', '/admin/users/create'] as $url) {
        $this->get($url)->assertOk()->assertSee(__('admin.demo.banner_admin'));
    }

    $this->get('/admin/updates')->assertForbidden();
    $this->get('/admin/plugins/market-connection')->assertForbidden();
    expect(EditProfile::canAccess())->toBeFalse();
});

it('lets the demo administrator save settings', function () {
    $this->actingAs(demoAdmin());

    Livewire\Livewire::test(\App\Filament\Pages\SiteSettings::class)
        ->set('data.general.site_title', 'Visitor title')
        ->call('save')
        ->assertNotNotified(__('admin.demo.blocked'));

    expect(app(\App\Core\Settings\Settings::class)->get('general.site_title'))->toBe('Visitor title');
});

it('blocks plugin ZIP uploads, core updates, the domain change and the market connection for the demo administrator only', function () {
    $this->actingAs(demoAdmin());

    Livewire\Livewire::test(\App\Filament\Pages\Plugins\ManagePlugins::class)
        ->call('installPackage')
        ->assertNotified(__('admin.demo.blocked'));

    $demo = auth()->user();
    $guard = \App\Demo\DemoGuard::class;
    expect($guard::allows($demo, \App\Filament\Pages\Plugins\ManagePlugins::class, 'activateSelected'))->toBeTrue()
        ->and($guard::allows($demo, \App\Filament\Pages\Marketplace::class, 'install'))->toBeTrue()
        ->and($guard::allows($demo, \App\Filament\Pages\ManageThemes::class, 'installPackage'))->toBeFalse()
        ->and($guard::allows($demo, \App\Filament\Pages\ManageThemes::class, '_startUpload'))->toBeFalse()
        ->and($guard::allows($demo, \App\Filament\Pages\ManageThemes::class, 'activate'))->toBeTrue()
        ->and($guard::allows($this->admin, \App\Filament\Pages\ManageThemes::class, 'installPackage'))->toBeTrue()
        ->and($guard::allows($demo, \App\Filament\Pages\Updates::class, 'updateNow'))->toBeFalse()
        ->and($guard::allows($demo, \App\Filament\Pages\Plugins\MarketConnection::class, 'connect'))->toBeFalse()
        ->and($guard::allowsDomainChange($demo))->toBeFalse()
        ->and($guard::allows($this->admin, \App\Filament\Pages\Plugins\ManagePlugins::class, 'installPackage'))->toBeTrue()
        ->and($demo->can('updates.manage'))->toBeFalse()
        ->and($demo->can('settings.manage'))->toBeTrue();
});

it('lets the demo administrator manage visitor users but not administrators or the demo accounts', function () {
    $demo = demoAdmin();
    $editor = User::query()->where('email', config('qalam.demo.email'))->firstOrFail();
    $visitor = User::factory()->role('author')->create();

    expect($demo->can('create', User::class))->toBeTrue()
        ->and($demo->can('update', $visitor))->toBeTrue()
        ->and($demo->can('delete', $visitor))->toBeTrue()
        ->and($demo->can('update', $this->admin))->toBeFalse()
        ->and($demo->can('delete', $this->admin))->toBeFalse()
        ->and($demo->can('update', $editor))->toBeFalse()
        ->and($demo->can('update', $demo))->toBeFalse();
});

it('blocks theme ZIP uploads for the demo administrator', function () {
    $this->actingAs(demoAdmin());

    Livewire\Livewire::test(\App\Filament\Pages\ManageThemes::class)
        ->call('installPackage')
        ->assertNotified(__('admin.demo.blocked'));
});

it('does not offer or accept the admin role from the demo administrator, even in a forged payload', function () {
    $demo = demoAdmin();
    $this->actingAs($demo);
    $adminRole = \Spatie\Permission\Models\Role::findByName('admin');
    $authorRole = \Spatie\Permission\Models\Role::findByName('author');

    $component = Livewire\Livewire::test(\App\Filament\Resources\Users\Pages\CreateUser::class)
        ->fillForm(['name' => 'Visitor', 'email' => 'visitor@example.com', 'locale' => 'ar', 'password' => 'secret-pass-123', 'roles' => [(string) $adminRole->id]])
        ->call('create');

    expect(User::query()->where('email', 'visitor@example.com')->first()?->hasRole('admin'))->not->toBeTrue();

    // A forged payload that slips past validation still cannot grant the role.
    $visitor = User::factory()->role('author')->create();
    $saved = \App\Demo\DemoGuard::guardRoles($demo, $visitor, [$adminRole->id, $authorRole->id]);
    expect($saved)->toBe([$authorRole->id]);

    Livewire\Livewire::test(\App\Filament\Resources\Users\Pages\EditUser::class, ['record' => $visitor->getRouteKey()])
        ->fillForm(['roles' => [(string) $adminRole->id, (string) $authorRole->id]])
        ->call('save');

    expect($visitor->fresh()->hasRole('admin'))->toBeFalse();

    // Nor can it take the role away from an existing administrator.
    expect(\App\Demo\DemoGuard::guardRoles($demo, $this->admin, [$authorRole->id]))->toContain($adminRole->id)
        // Real administrators are not limited.
        ->and(\App\Demo\DemoGuard::guardRoles($this->admin, $visitor, [$adminRole->id]))->toBe([$adminRole->id]);
});

it('blocks every action and the page of the backup plugin for the demo administrator', function () {
    $demo = demoAdmin();
    $guard = \App\Demo\DemoGuard::class;
    $page = \App\Filament\Pages\BackupPage::class;

    foreach (['upload', 'fetchRemote', 'restore', 'mount', '_startUpload'] as $method) {
        expect($guard::allows($demo, $page, $method))->toBeFalse();
    }

    expect($guard::allowsPage($demo, $page))->toBeFalse()
        ->and($guard::allowsPage($demo, '\\'.$page))->toBeFalse()
        ->and($guard::allowsPage($this->admin, $page))->toBeTrue()
        ->and($guard::allows($this->admin, $page, 'restore'))->toBeTrue()
        ->and($guard::allowsPage($demo, \App\Filament\Pages\Plugins\MarketConnection::class))->toBeFalse()
        ->and($guard::allowsPage($demo, \App\Filament\Pages\SiteSettings::class))->toBeTrue();

    // The admin-panel middleware enforces it on the page route.
    $request = Illuminate\Http\Request::create('/admin/backup');
    $request->setUserResolver(fn () => $demo);
    $request->setRouteResolver(fn () => new Illuminate\Routing\Route('GET', 'admin/backup', ['uses' => $page.'@__invoke']));

    expect(fn () => (new \App\Http\Middleware\BlockDemoPages)->handle($request, fn () => response('ok')))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);

    $request->setUserResolver(fn () => $this->admin);
    expect((new \App\Http\Middleware\BlockDemoPages)->handle($request, fn () => response('ok'))->getContent())->toBe('ok');
});

it('never lets the demo administrator change the login of a demo account or an administrator, by any path', function () {
    $demo = demoAdmin();
    $editor = User::query()->where('email', config('qalam.demo.email'))->firstOrFail();
    $visitor = User::factory()->role('author')->create();
    $this->actingAs($demo);

    // Straight model saves, bypassing policies and forms.
    $demo->forceFill(['email' => 'mine@example.com', 'password' => 'taken-over-123'])->save();
    $editor->forceFill(['password' => 'taken-over-123'])->save();
    $this->admin->forceFill(['email' => 'owner@example.com'])->save();

    expect($demo->fresh()->email)->toBe(config('qalam.demo.admin_email'))
        ->and(Illuminate\Support\Facades\Hash::check('taken-over-123', $demo->fresh()->password))->toBeFalse()
        ->and(Illuminate\Support\Facades\Hash::check('taken-over-123', $editor->fresh()->password))->toBeFalse()
        ->and($this->admin->fresh()->email)->not->toBe('owner@example.com');

    // Harmless columns and visitor accounts still save.
    $demo->refresh();
    $editor->refresh();
    $demo->forceFill(['locale' => 'en'])->save();
    $visitor->forceFill(['name' => 'Renamed'])->save();

    expect($demo->fresh()->locale)->toBe('en')
        ->and($visitor->fresh()->name)->toBe('Renamed');

    // A real administrator is not limited.
    $this->actingAs($this->admin);
    $editor->forceFill(['name' => 'Editor renamed'])->save();
    expect($editor->fresh()->name)->toBe('Editor renamed');
});

it('lets a real administrator grant the admin role', function () {
    config(['qalam.demo.enabled' => true]);
    $this->actingAs($this->admin);
    $adminRole = \Spatie\Permission\Models\Role::findByName('admin');
    $visitor = User::factory()->role('author')->create();

    Livewire\Livewire::test(\App\Filament\Resources\Users\Pages\EditUser::class, ['record' => $visitor->getRouteKey()])
        ->fillForm(['roles' => [(string) $adminRole->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($visitor->fresh()->hasRole('admin'))->toBeTrue();
});

it('saves the whole demo and puts it back, removing what visitors added', function () {
    $root = sys_get_temp_dir().'/qalam-demo-'.uniqid();
    File::ensureDirectoryExists($root.'/themes/qalam-default');
    File::put($root.'/themes/qalam-default/theme.json', 'original');
    File::ensureDirectoryExists($root.'/plugins/qalam-seo');
    File::put($root.'/plugins/qalam-seo/plugin.json', 'seo');
    File::ensureDirectoryExists($root.'/storage/app/private/qalam-downloads');
    File::put($root.'/storage/app/private/qalam-downloads/guide.pdf', 'pdf');

    $database = new class extends \App\Updater\DatabaseBackup
    {
        public int $restored = 0;

        public function backup(string $file): bool
        {
            return file_put_contents($file, "DROP TABLE IF EXISTS `posts`;--q\n") !== false;
        }

        public function restore(string $file): void
        {
            $this->restored++;
        }
    };

    $snapshot = new \App\Demo\DemoSnapshot($database, $root, $root.'/snapshot');
    $snapshot->take();

    File::put($root.'/themes/qalam-default/theme.json', 'changed by a visitor');
    File::ensureDirectoryExists($root.'/plugins/visitor-plugin');
    File::put($root.'/plugins/visitor-plugin/plugin.json', 'new');
    File::deleteDirectory($root.'/plugins/qalam-seo');
    // Plugin files on the private local disk (downloads): a deleted one comes back, an upload goes.
    File::delete($root.'/storage/app/private/qalam-downloads/guide.pdf');
    File::put($root.'/storage/app/private/qalam-downloads/visitor-upload.zip', 'big');

    $snapshot->restore();

    expect(File::get($root.'/themes/qalam-default/theme.json'))->toBe('original')
        ->and(File::get($root.'/plugins/qalam-seo/plugin.json'))->toBe('seo')
        ->and(File::get($root.'/storage/app/private/qalam-downloads/guide.pdf'))->toBe('pdf')
        ->and(is_file($root.'/storage/app/private/qalam-downloads/visitor-upload.zip'))->toBeFalse()
        ->and(is_dir($root.'/plugins/visitor-plugin'))->toBeFalse()
        ->and($database->restored)->toBe(1);

    File::deleteDirectory($root);
});

function snapshotFixture(): array
{
    $root = sys_get_temp_dir().'/qalam-demo-'.uniqid();
    File::ensureDirectoryExists($root.'/plugins/qalam-seo');
    File::put($root.'/plugins/qalam-seo/plugin.json', 'seo');
    File::ensureDirectoryExists($root.'/themes/qalam-default');
    File::put($root.'/themes/qalam-default/theme.json', 'original');

    $database = new class extends \App\Updater\DatabaseBackup
    {
        public int $restored = 0;

        public function backup(string $file): bool
        {
            return file_put_contents($file, "DROP TABLE IF EXISTS `posts`;--q\n") !== false;
        }

        public function restore(string $file): void
        {
            $this->restored++;
        }
    };

    $snapshot = new \App\Demo\DemoSnapshot($database, $root, $root.'/snapshot');
    $snapshot->take();

    return [$root, $snapshot, $database];
}

it('leaves the live site untouched when the snapshot cannot be unpacked', function () {
    [$root, $snapshot, $database] = snapshotFixture();
    File::put($root.'/plugins/qalam-seo/plugin.json', 'live');
    File::put($root.'/snapshot/files.zip', 'not a zip');

    expect(fn () => $snapshot->restore())->toThrow(RuntimeException::class);

    expect(File::get($root.'/plugins/qalam-seo/plugin.json'))->toBe('live')
        ->and(File::get($root.'/themes/qalam-default/theme.json'))->toBe('original')
        ->and($database->restored)->toBe(0);

    File::deleteDirectory($root);
});

it('keeps the files visitors left untouched instead of writing them again', function () {
    [$root, $snapshot, $database] = snapshotFixture();
    touch($root.'/plugins/qalam-seo/plugin.json', 1_000_000_000);
    File::put($root.'/themes/qalam-default/theme.json', 'changed by a visitor');

    $snapshot->restore();

    clearstatcache();
    expect(File::get($root.'/plugins/qalam-seo/plugin.json'))->toBe('seo')
        ->and(filemtime($root.'/plugins/qalam-seo/plugin.json'))->toBe(1_000_000_000)
        ->and(File::get($root.'/themes/qalam-default/theme.json'))->toBe('original')
        ->and($database->restored)->toBe(1)
        ->and(is_dir($root.'/.demo-restore'))->toBeFalse();

    File::deleteDirectory($root);
});

it('puts back a folder that an interrupted swap left aside', function () {
    [$root, $snapshot] = snapshotFixture();

    // A run that was killed right after moving plugins/ aside.
    File::ensureDirectoryExists($root.'/.demo-restore/retired');
    rename($root.'/plugins', $root.'/.demo-restore/retired/plugins');
    File::put($root.'/snapshot/files.zip', 'not a zip');

    expect(fn () => $snapshot->restore())->toThrow(RuntimeException::class);

    expect(File::get($root.'/plugins/qalam-seo/plugin.json'))->toBe('seo')
        ->and(is_dir($root.'/.demo-restore'))->toBeFalse();

    File::deleteDirectory($root);
});

it('rebuilds the demo with the default theme', function () {
    config(['qalam.demo.enabled' => true]);
    app(\App\Core\Settings\Settings::class)->set('appearance.theme', 'some-other-theme');

    $this->artisan('qalam:demo', ['--rebuild' => true])->assertSuccessful();

    expect(app(\App\Core\Settings\Settings::class)->get('appearance.theme'))->toBe('qalam-default');
});

it('restores the shared demo logins on reset, including passwords and two-factor setup', function () {
    $admin = demoAdmin();
    $admin->forceFill(['password' => 'changed-by-visitor', 'app_authentication_secret' => 'SECRET'])->save();

    $this->artisan('qalam:demo', ['--reset' => true])->assertSuccessful();

    $admin = $admin->fresh();
    expect(\Illuminate\Support\Facades\Hash::check(config('qalam.demo.admin_password'), $admin->password))->toBeTrue()
        ->and($admin->app_authentication_secret)->toBeNull()
        ->and($admin->hasRole('admin'))->toBeTrue();
});

it('keeps the security plugin on and the analytics settings locked for the demo administrator', function () {
    $admin = demoAdmin();

    expect(\App\Demo\DemoGuard::protectsPlugin($admin, 'qalam-security'))->toBeTrue()
        ->and(\App\Demo\DemoGuard::protectsPlugin($admin, 'qalam-forms'))->toBeFalse()
        ->and(\App\Demo\DemoGuard::locksSettings($admin, 'qalam-analytics'))->toBeTrue()
        ->and(\App\Demo\DemoGuard::locksSettings($admin, 'qalam-seo'))->toBeFalse()
        ->and(\App\Demo\DemoGuard::protectsPlugin($this->admin, 'qalam-security'))->toBeFalse()
        ->and(\App\Demo\DemoGuard::locksSettings($this->admin, 'qalam-analytics'))->toBeFalse();
});

it('keeps the adsense pages and the security activity log away from the demo administrator', function () {
    $admin = demoAdmin();

    expect(\App\Demo\DemoGuard::allowsPage($admin, 'QalamAds\Adsense\Filament\AdsensePage'))->toBeFalse()
        ->and(\App\Demo\DemoGuard::allows($admin, 'QalamAds\Adsense\Filament\AdsensePage', 'save'))->toBeFalse()
        ->and(\App\Demo\DemoGuard::allowsPage($admin, 'QalamSecurity\Filament\Resources\Activity\Pages\ListActivity'))->toBeFalse()
        ->and(\App\Demo\DemoGuard::allowsPage($this->admin, 'QalamAds\Adsense\Filament\AdsensePage'))->toBeTrue();
});

it('ignores a stored SMTP server in demo mode so visitors cannot route site mail through their own host', function () {
    app(\App\Core\Settings\Settings::class)->setMany(['mail.mailer' => 'smtp', 'mail.host' => 'smtp.attacker.test', 'mail.port' => 2525]);
    config(['mail.default' => 'log', 'mail.mailers.smtp.host' => 'localhost']);
    $configure = fn () => (fn () => $this->configureMail())->call(app()->getProvider(\App\Providers\AppServiceProvider::class));

    config(['qalam.demo.enabled' => true]);
    $configure();
    expect(config('mail.default'))->toBe('log')
        ->and(config('mail.mailers.smtp.host'))->toBe('localhost');

    config(['qalam.demo.enabled' => false]);
    $configure();
    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp.attacker.test');
});

it('switches on the built-in features the demo shows off', function () {
    $plugins = app(\App\Plugins\PluginManager::class);
    $plugins->refresh();

    $this->artisan('qalam:demo', ['--force' => true])->assertSuccessful();

    $plugins->forgetRecords();

    foreach (\App\Demo\DemoContent::FEATURES as $slug) {
        expect($plugins->isActive($slug))->toBeTrue($slug.' should be on');
    }
});

it('keeps the demo admin out of the roles editor, so no role can be given update rights', function () {
    $this->actingAs($demo = demoAdmin());

    $this->get('/admin/roles')->assertForbidden();
    expect(App\Demo\DemoGuard::allows($demo, App\Filament\Resources\Roles\Pages\EditRole::class, 'save'))->toBeFalse();
});
