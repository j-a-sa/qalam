<?php

use App\Core\Cache\PageCache;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Widgets\StatsOverview;
use App\Models\Category;
use App\Models\Media;
use App\Models\User;
use App\Plugins\HookRegistry;
use App\Plugins\Hooks;
use App\Plugins\PackageInstaller;
use App\Plugins\PluginManager;
use App\Plugins\SafeMode;
use App\Themes\ThemeManager;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Navigation\NavigationItem;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\Mime\Address;
use Tests\Support\PluginFixture;

beforeEach(function () {
    $this->fired = [];
    $this->record = function (string $hook): void {
        Hooks::action($hook, function (mixed ...$args) use ($hook) {
            $this->fired[$hook][] = $args;
        });
    };
});

afterEach(function () {
    app(HookRegistry::class)->clear();
    PluginFixture::cleanup();
    app(SafeMode::class)->clear();
});

it('lets plugins add table columns, row actions and bulk actions to admin lists, ignoring wrong entries', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    Category::query()->create(['name' => 'أخبار', 'slug' => 'news', 'locale' => 'ar']);

    Hooks::filter('admin.categories.columns', fn (array $columns) => [...$columns, TextColumn::make('description')->label('Plugin column'), 'not a column']);
    Hooks::filter('admin.categories.actions', fn (array $actions) => array_slice($actions, 0, 1));
    Hooks::filter('admin.posts.bulk_actions', fn (array $actions) => [...$actions, BulkAction::make('pluginBulk')->action(fn () => null), 42]);

    Livewire::test(ListCategories::class)
        ->assertSuccessful()
        ->assertTableColumnExists('description')
        ->assertTableActionExists('edit')
        ->assertTableActionDoesNotExist('delete');

    Livewire::test(ListPosts::class)
        ->assertSuccessful()
        ->assertTableBulkActionExists('pluginBulk');
});

it('lets plugins add fields to admin forms and header buttons to lists', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Hooks::filter('admin.users.form', fn (array $components) => [...$components, TextInput::make('nickname')]);
    Hooks::filter('admin.categories.header_actions', fn (array $actions) => [...$actions, \Filament\Actions\Action::make('importCategories')]);

    Livewire::test(CreateUser::class)->assertFormFieldExists('nickname');
    Livewire::test(ListCategories::class)->assertActionExists('importCategories');
});

it('filters the admin navigation and the dashboard widgets', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $seen = false;

    Hooks::filter('admin.navigation.items', fn (array $items) => [...$items, NavigationItem::make('Plugin shortcut')->url('https://example.test/plugin'), 'broken']);
    Hooks::filter('admin.navigation.groups', function (array $groups) use (&$seen) {
        $seen = true;

        return $groups;
    });

    $this->get('/admin/categories')->assertOk()->assertSee('Plugin shortcut');
    expect($seen)->toBeTrue();

    Hooks::filter('admin.dashboard.widgets', fn (array $widgets) => [StatsOverview::class, 'NotAWidget']);

    expect((new Dashboard)->getWidgets())->toBe([StatsOverview::class]);
});

it('fires media hooks and applies the image sizes, quality and upload data filters', function () {
    Storage::fake('uploads');
    $disk = Storage::disk('uploads');
    $image = imagecreatetruecolor(1200, 800);
    ob_start();
    imagejpeg($image);
    $disk->put('2026/12/photo.jpg', ob_get_clean());

    foreach (['media.image.processing', 'media.image.processed', 'media.file.deleting', 'media.file.deleted'] as $hook) {
        ($this->record)($hook);
    }

    $qualities = [];
    Hooks::filter('media.image.sizes', fn (array $sizes) => ['square' => [100, 100, true], 'bad name!' => [10, 10, true], 'huge' => ['x', 1]]);
    Hooks::filter('media.image.quality', function (int $quality, string $mime, string $size) use (&$qualities) {
        if ($mime === 'image/jpeg') {
            $qualities[$size] = $quality;
        }

        return 60;
    });
    Hooks::filter('media.file.uploading', fn (array $data) => ['folder' => ' منتجات // أحذية '] + $data);

    $media = Media::query()->create([
        'disk' => 'uploads',
        'path' => '2026/12/photo.jpg',
        'filename' => 'photo.jpg',
        'original_name' => 'photo.jpg',
        'mime' => 'image/jpeg',
        'size' => $disk->size('2026/12/photo.jpg'),
    ])->fresh();

    expect(array_keys($media->variants))->toBe(['square'])
        ->and($media->variants['square'])->toMatchArray(['width' => 100, 'height' => 100])
        ->and($media->folder)->toBe('منتجات/أحذية')
        ->and($qualities)->toBe(['square' => 82])
        ->and($this->fired['media.image.processing'][0][0]->is($media))->toBeTrue()
        ->and(array_keys($this->fired['media.image.processed'][0][1]))->toBe(['square']);

    $media->delete();

    expect($this->fired)->toHaveKeys(['media.file.deleting', 'media.file.deleted'])
        ->and($disk->exists('2026/12/photo-square.jpg'))->toBeFalse();
});

it('fires user account, session, password and role hooks without passing the password', function () {
    foreach (['user.account.created', 'user.account.updated', 'user.password.changed', 'user.session.login', 'user.session.login_failed', 'user.role.attached', 'user.role.detached', 'user.account.deleted'] as $hook) {
        ($this->record)($hook);
    }

    $user = User::factory()->create(['email' => 'reader@example.test', 'password' => 'secret-pass-1']);

    expect(Auth::attempt(['email' => 'reader@example.test', 'password' => 'wrong-password']))->toBeFalse();
    expect(Auth::attempt(['email' => 'reader@example.test', 'password' => 'secret-pass-1']))->toBeTrue();

    $user->update(['password' => 'another-pass-2']);
    $user->syncRoles(['author']);
    $user->syncRoles(['editor']);

    [$failedUser, $failedLogin, $guard] = $this->fired['user.session.login_failed'][0];

    expect($failedUser->is($user))->toBeTrue()
        ->and($failedLogin)->toBe('reader@example.test')
        ->and($guard)->toBe('web')
        ->and($this->fired['user.session.login_failed'][0])->toHaveCount(3)
        ->and($this->fired['user.account.created'][0][0]->is($user))->toBeTrue()
        ->and($this->fired['user.session.login'][0][0]->is($user))->toBeTrue()
        ->and($this->fired['user.password.changed'])->toHaveCount(1)
        ->and($this->fired['user.account.updated'][0][1])->toContain('password')
        ->and(collect($this->fired['user.role.attached'])->pluck(1)->all())->toBe([['author'], ['editor']])
        ->and(collect($this->fired['user.role.detached'])->pluck(1)->all())->toBe([['author']]);

    $user->delete();

    expect($this->fired['user.account.deleted'])->toHaveCount(1);
});

it('filters the subject, body and recipients of outgoing mail, and can stop it', function () {
    ($this->record)('mail.message.sent');

    Hooks::filter('mail.message.subject', fn (string $subject) => '[Qalam] '.$subject);
    Hooks::filter('mail.message.text', fn (string $text) => $text."\n-- sent by a plugin");
    Hooks::filter('mail.message.recipients', fn (array $recipients) => ['to' => [new Address('copy@example.test')], 'cc' => [], 'bcc' => ['not an address']]);

    $mailer = Mail::mailer('array');
    $mailer->raw('Hello there', fn ($message) => $message->to('reader@example.test')->subject('Welcome'));

    $sent = $mailer->getSymfonyTransport()->messages()->last()->getOriginalMessage();

    expect($sent->getSubject())->toBe('[Qalam] Welcome')
        ->and($sent->getTextBody())->toContain('sent by a plugin')
        ->and(array_map(fn (Address $a) => $a->getAddress(), $sent->getTo()))->toBe(['copy@example.test'])
        ->and($sent->getBcc())->toBe([])
        ->and($this->fired['mail.message.sent'])->toHaveCount(1);

    Hooks::filter('mail.message.allowed', fn () => false);
    $mailer->raw('Blocked', fn ($message) => $message->to('reader@example.test')->subject('Nope'));

    expect($mailer->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('fires notification hooks and lets plugins stop a channel', function () {
    config(['mail.default' => 'array']);
    ($this->record)('notification.message.sent');
    $user = User::factory()->create();
    $notification = new class extends Notification
    {
        public function via(object $notifiable): array
        {
            return ['mail'];
        }

        public function toMail(object $notifiable): MailMessage
        {
            return (new MailMessage)->subject('Hi')->line('Hello');
        }
    };

    $user->notify($notification);

    expect($this->fired['notification.message.sent'][0][2])->toBe('mail');

    Hooks::filter('notification.channel.allowed', fn (bool $send, string $channel) => $channel !== 'mail');
    $user->notify($notification);

    expect($this->fired['notification.message.sent'])->toHaveCount(1)
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('fires hooks around every scheduled task', function () {
    config(['qalam.scheduler_heartbeat_file' => sys_get_temp_dir().'/qalam-heartbeat-'.uniqid()]);
    ($this->record)('schedule.task.starting');
    ($this->record)('schedule.task.finished');

    $this->artisan('schedule:run')->assertSuccessful();

    expect(collect($this->fired['schedule.task.starting'])->pluck(0))->toContain('qalam:scheduler-heartbeat')
        ->and(collect($this->fired['schedule.task.finished'])->pluck(0))->toContain('qalam:scheduler-heartbeat');

    @unlink((string) config('qalam.scheduler_heartbeat_file'));
});

it('fires the plugin lifecycle hooks before and after each step', function () {
    foreach (['plugin.activating', 'plugin.activated', 'plugin.deactivating', 'plugin.package.installing', 'plugin.package.installed', 'plugin.package.uninstalling', 'plugin.package.uninstalled'] as $hook) {
        ($this->record)($hook);
    }

    $plugins = app(PluginManager::class);
    $source = PluginFixture::make();
    $copy = $source.'-zip';
    $json = json_decode(File::get(base_path('plugins/'.$source.'/plugin.json')), true);
    $json['slug'] = $copy;
    File::put(base_path('plugins/'.$source.'/plugin.json'), json_encode($json));
    $zip = PluginFixture::zip(base_path('plugins/'.$source), $copy);
    PluginFixture::$created[] = base_path('plugins/'.$copy);

    app(PackageInstaller::class)->install($zip, 'plugin');
    $plugins->refresh();
    expect($plugins->activate($copy))->toBe([]);
    $plugins->uninstall($copy);

    expect(collect($this->fired['plugin.package.installing'])->pluck(0)->all())->toBe([$copy])
        ->and($this->fired['plugin.package.installed'][0])->toBe([$copy, '1.0.0'])
        ->and($this->fired['plugin.activating'][0])->toBe([$copy])
        ->and($this->fired['plugin.activated'][0])->toBe([$copy])
        ->and($this->fired['plugin.deactivating'][0])->toBe([$copy])
        ->and($this->fired['plugin.package.uninstalling'][0])->toBe([$copy])
        ->and($this->fired['plugin.package.uninstalled'][0])->toBe([$copy]);
});

it('fires cache flush and theme activation hooks', function () {
    foreach (['cache.site.flushing', 'cache.site.flushed', 'appearance.theme.activating', 'appearance.theme.activated'] as $hook) {
        ($this->record)($hook);
    }

    app(PageCache::class)->flush();
    app(ThemeManager::class)->activate(ThemeManager::DEFAULT);

    expect($this->fired)->toHaveKeys(['cache.site.flushing', 'cache.site.flushed'])
        ->and($this->fired['appearance.theme.activated'][0][0]->slug)->toBe(ThemeManager::DEFAULT)
        ->and($this->fired['appearance.theme.activating'][0][0]->slug)->toBe(ThemeManager::DEFAULT);
});
