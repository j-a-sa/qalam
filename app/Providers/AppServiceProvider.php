<?php

declare(strict_types=1);

namespace App\Providers;

use App\Core\Cache\PageCache;
use App\Core\Content\ContentRenderer;
use App\Core\Dates\QalamDate;
use App\Core\Media\ImageProcessor;
use App\Core\Settings\Settings;
use App\Installer\Installer;
use App\Models\Category;
use App\Models\Media;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Plugins\Hooks;
use App\Policies\CategoryPolicy;
use App\Policies\MediaPolicy;
use App\Policies\MenuPolicy;
use App\Policies\PostPolicy;
use App\Policies\TagPolicy;
use App\Policies\UserPolicy;
use App\Themes\Dock;
use App\Themes\ThemeManager;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Releases\ReleaseVerifier::class, fn () => new \App\Releases\ReleaseVerifier(\App\Releases\PublicKey::BASE64));
        $this->app->singleton(Settings::class);
        $this->app->singleton(QalamDate::class);
        $this->app->singleton(ContentRenderer::class);
        $this->app->singleton(\App\Branding\Signature::class);
        $this->app->singleton(ImageProcessor::class);
        $this->app->singleton(PageCache::class);
        $this->app->singleton(\App\Core\Cache\ObjectCache::class);
        $this->app['config']->set('cache.stores.'.\App\Core\Cache\ObjectCache::STORE, \App\Core\Cache\ObjectCache::storeConfig());
        $this->app->singleton(ThemeManager::class);
        $this->app->alias(Settings::class, \App\Contracts\SettingsStore::class);
        $this->app->alias(PageCache::class, \App\Contracts\PageCacheStore::class);
        $this->app->singleton(\App\Contracts\Searcher::class, \App\Search\SearchService::class);
        $this->app->singleton(\App\Contracts\ContentRepository::class, \App\Core\Content\ContentService::class);
        $this->app->singleton(\App\Contracts\MediaLibrary::class, \App\Core\Media\MediaService::class);
        $this->app->singleton(\App\Contracts\AdminNotifier::class, \App\Core\System\AdminMail::class);
        $this->app->extend('translation.loader', fn ($loader) => new \App\Core\Translation\OverrideLoader($loader));

        $this->app['config']->set('filesystems.disks.uploads', [
            'driver' => 'local',
            'root' => public_path('uploads'),
            'url' => rtrim((string) $this->app['config']->get('app.url'), '/').'/uploads',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ]);

        if ($this->app['config']->get('session.secure') === null && str_starts_with(strtolower((string) $this->app['config']->get('app.url')), 'https://')) {
            $this->app['config']->set('session.secure', true);
        }
    }

    /**
     * Once installed, every generated absolute URL uses the site's own APP_URL instead of the request's
     * Host header. Otherwise a request with a forged Host could put the attacker's domain into password
     * reset links (member and admin), cached pages and feeds. The installer (no marker yet) still uses
     * the request host, because APP_URL is only written at its last step.
     */
    public static function pinRootUrl(): bool
    {
        $url = rtrim((string) config('app.url'), '/');
        $installed = filter_var(config('qalam.force_installed'), FILTER_VALIDATE_BOOLEAN) || is_file((string) config('qalam.installed_marker'));

        if (! $installed || ! preg_match('~^https?://[^/?#\s]+(/[^?#\s]*)?$~i', $url)) {
            return false;
        }

        URL::forceRootUrl($url);

        return true;
    }

    public function boot(): void
    {
        if (($proxies = (string) config('qalam.trusted_proxies')) !== '') {
            \Illuminate\Http\Middleware\TrustProxies::at($proxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $proxies)))));
        }

        config(['session.cookie' => \App\Branding\Signature::COOKIE]);

        config(['livewire.payload.max_nesting_depth' => 64, 'livewire.payload.max_size' => 4 * 1024 * 1024]);

        Model::preventLazyLoading(! $this->app->isProduction());

        if (str_starts_with((string) config('app.url'), 'https://') && ! $this->app->runningUnitTests()) {
            URL::forceScheme('https');
        }

        if (! $this->app->runningUnitTests()) {
            self::pinRootUrl();
        }

        $this->registerAuthorization();
        $this->registerEvents();
        $this->configureDatePickers();
        // A file field's value is client-controlled: without this, an author could submit the path of
        // any existing upload (another user's file, or uploads/.htaccess) instead of a fresh upload.
        \Filament\Forms\Components\FileUpload::configureUsing(fn (\Filament\Forms\Components\FileUpload $upload) => $upload->preventFilePathTampering(
            allowFilePathUsing: fn (string $file, \Filament\Forms\Components\FileUpload $component) => self::savedSettingsFile($file, $component),
        )->saveUploadedFileUsing(function (\Filament\Forms\Components\BaseFileUpload $component, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file): ?string {
            $path = $component->saveUploadedFile($file);

            if (is_string($path) && $path !== '') {
                self::rememberUpload($component->getDiskName(), $path);
            }

            return $path;
        }));
        $this->configureMail();
        Hooks::filter('theme.footer', fn (string $html) => $html.\App\Core\Content\PrivacyPage::footerLink(), 80);
        Hooks::filter('theme.body_end', fn (string $html) => $html.Dock::script(), 1000);
        Hooks::filter('theme.body_end', fn (string $html) => $html.\App\Themes\ThemePreview::bar(), 1001);
        Hooks::filter('theme.html', fn ($html) => \App\Themes\ThemeAssets::inject((string) $html), 1);
        Hooks::filter('frontend.response', fn ($response) => \App\Themes\ThemeAssets::withLinkHeader($response), 5);
        Hooks::filter('post.content', fn ($html, $post = null) => \App\Core\Media\ResponsiveImages::apply((string) $html, $post instanceof Post && ! $post->featured_media_id), 5);
    }

    private function registerAuthorization(): void
    {
        Gate::before(function (User $user, string $ability, array $arguments) {
            $target = $arguments[0] ?? null;

            if ($ability === 'delete' && $target instanceof User && $target->is($user)) {
                return false;
            }

            // The public demo administrator: no core updates, and no editing of administrators.
            if (($demo = \App\Demo\DemoGuard::gate($user, $ability, $target)) !== null) {
                return $demo;
            }

            return $user->hasRole('admin') ? true : null;
        });

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Post::class, PostPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Tag::class, TagPolicy::class);
        Gate::policy(Media::class, MediaPolicy::class);
        Gate::policy(Menu::class, MenuPolicy::class);
    }

    private function registerEvents(): void
    {
        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        Media::created(fn (Media $media) => app(ImageProcessor::class)->handleUpload($media));

        Hooks::action('plugin.activated', fn () => \App\Filament\Support\AdminHubs::flush());
        Hooks::action('plugin.deactivated', fn () => \App\Filament\Support\AdminHubs::flush());

        Post::saved(function (Post $post) {
            Hooks::doAction('post.saved', $post);

            if ($post->status === Post::PUBLISHED && (($post->wasRecentlyCreated && $post->getChanges() === []) || $post->wasChanged('status'))) {
                Hooks::doAction('post.published', $post);
            }
        });

        Post::updated(function (Post $post) {
            $changed = array_diff(array_keys($post->getChanges()), ['updated_at', 'content_html', 'search_text']);

            if ($changed !== [] && ! ($post->status === Post::PUBLISHED && $post->wasChanged('status'))) {
                Hooks::doAction('post.updated', $post);
            }
        });

        Post::deleted(fn (Post $post) => Hooks::doAction('post.deleted', $post));
        Media::created(fn (Media $media) => Hooks::doAction('media.uploaded', $media));

        foreach ([Category::class => 'terms', Tag::class => 'terms', Menu::class => 'menus', MenuItem::class => 'menus'] as $model => $group) {
            $changed = function () use ($group) {
                app(\App\Core\Cache\ObjectCache::class)->forget($group);
                app(PageCache::class)->flush();
            };
            $model::saved($changed);
            $model::deleted($changed);
        }

        $visible = fn (Post $post) => $post->status === Post::PUBLISHED || $post->getOriginal('status') === Post::PUBLISHED;
        $changed = function (Post $post) use ($visible) {
            if ($visible($post)) {
                app(PageCache::class)->flush();
                \App\Core\Cache\PageWarmer::enqueue(\App\Core\Cache\PageWarmer::affectedUrls($post));
            }
        };
        Post::saved($changed);
        Post::deleted($changed);
        Media::updated(fn (Media $media) => $media->wasChanged(['alt', 'caption', 'path', 'disk']) ? app(PageCache::class)->flush() : null);
        Media::deleted(fn () => app(PageCache::class)->flush());
        User::updated(fn (User $user) => $user->wasChanged(['name', 'slug', 'bio']) ? app(PageCache::class)->flush() : null);

        MenuItem::creating(function (MenuItem $item) {
            if (! $item->menu_id && $item->parent_id) {
                $item->menu_id = MenuItem::query()->whereKey($item->parent_id)->value('menu_id');
            }
        });
    }

    /**
     * Settings pages have no record, so Filament cannot tell a saved image from a tampered path and refuses
     * every save once an image exists. There, a path is accepted when it is a file inside the field's own
     * folder on its own disk, or exactly the value already saved for that setting (an image placed elsewhere
     * when the site was set up, e.g. uploads/blueway/favicon.png). With a record, a path is accepted only when
     * the record already stores it (for example an image inside a Page Sections block in the post content).
     * On any form, a file this user uploaded in the last week (a block image saved in a modal and
     * reopened before the post is saved) is accepted. Create forms of resources accept nothing else, so an
     * author cannot claim another user's file and then delete it with the new record.
     */
    public static function savedSettingsFile(string $file, \Filament\Forms\Components\FileUpload $component): bool
    {
        if (self::uploadedByUser($component->getDiskName(), $file)) {
            return true;
        }

        if (($record = $component->getRecord()) !== null) {
            $attribute = preg_replace('/^data\./', '', (string) $component->getStatePath());

            return $record instanceof \Illuminate\Database\Eloquent\Model && self::storedOnRecord($file, $record, $component->getDisk(), is_string($attribute) && $attribute !== '' && ! str_contains($attribute, '.') ? $attribute : null);
        }

        if ($component->getLivewire() instanceof \Filament\Resources\Pages\Page) {
            return false;
        }

        if (self::isStoredSetting($file, $component)) {
            return true;
        }

        $directory = trim((string) $component->getDirectory(), '/');

        if ($directory === '' || str_contains($file, '..') || str_contains($file, '\\') || ! str_starts_with($file, $directory.'/')) {
            return false;
        }

        try {
            return $component->getDisk()->exists($file);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Remembers a file the signed-in user just uploaded, for a week, under its own cache key. A shared list in
     * the session lost entries when the editor's parallel requests saved the session over each other.
     */
    public static function rememberUpload(string $disk, string $path): void
    {
        if (($key = self::uploadKey($disk, $path)) !== null) {
            cache()->put($key, true, now()->addWeek());
        }
    }

    /** Whether the signed-in user uploaded this file on this disk in the last week. */
    public static function uploadedByUser(string $disk, string $file): bool
    {
        $key = $file === '' || str_contains($file, '..') ? null : self::uploadKey($disk, $file);

        return $key !== null && cache()->get($key) === true;
    }

    private static function uploadKey(string $disk, string $path): ?string
    {
        $user = auth()->id();

        return $user === null || $path === '' ? null : 'qalam.upload.'.hash('sha256', $user.'|'.$disk.'|'.$path);
    }

    /**
     * The path is the saved value of the field's own attribute or, for a field inside a block (a Page Sections
     * image in the post content), a value inside one of the record's saved JSON attributes; and the file
     * exists. A path the user typed into some other plain text column is not enough.
     */
    public static function storedOnRecord(string $file, \Illuminate\Database\Eloquent\Model $record, \Illuminate\Contracts\Filesystem\Filesystem $disk, ?string $attribute = null): bool
    {
        if ($file === '' || str_contains($file, '..') || str_contains($file, '\\')) {
            return false;
        }

        $found = false;
        $original = $record->getRawOriginal();
        $own = $attribute !== null && array_key_exists($attribute, $original);

        foreach ($own ? [$original[$attribute]] : $original as $value) {
            if (! is_string($value) || $found) {
                continue;
            }

            $decoded = json_decode($value, true);

            if (! $own && ! is_array($decoded)) {
                continue;
            }

            $values = is_array($decoded) ? $decoded : [$value];
            array_walk_recursive($values, function (mixed $stored) use (&$found, $file): void {
                $found = $found || $stored === $file;
            });
        }

        try {
            return $found && $disk->exists($file);
        } catch (\Throwable) {
            return false;
        }
    }

    /** The submitted path is the one already saved for this field's setting (data.general.favicon -> general.favicon), and the file exists. */
    private static function isStoredSetting(string $file, \Filament\Forms\Components\FileUpload $component): bool
    {
        $key = preg_replace('/^data\./', '', (string) $component->getStatePath());

        if ($file === '' || str_contains($file, '..') || $key === null || ! str_contains($key, '.')) {
            return false;
        }

        try {
            return app(Settings::class)->get($key) === $file && $component->getDisk()->exists($file);
        } catch (\Throwable) {
            return false;
        }
    }

    private function configureDatePickers(): void
    {
        $apply = function (DatePicker|DateTimePicker $picker) {
            if ($picker instanceof \Filament\Forms\Components\TimePicker) {
                return;
            }

            $settings = app(QalamDate::class)->settings();
            $picker->firstDayOfWeek($settings->firstDayIndex() ?: 7)->timezone($settings->timezone);
        };

        DateTimePicker::configureUsing($apply);
        DatePicker::configureUsing($apply);
        FilamentTimezone::set(fn () => app(QalamDate::class)->settings()->timezone);
        // Evaluated per table, after the admin locale is set: the Arabic comma only in Arabic.
        Table::configureUsing(fn (Table $table) => $table->defaultDateDisplayFormat('j M Y')
            ->defaultDateTimeDisplayFormat(app()->getLocale() === 'ar' ? 'j M Y، H:i' : 'j M Y, H:i')
            ->afterReordering(fn () => app(PageCache::class)->flush()));
    }

    private function configureMail(): void
    {
        if (! Installer::isInstalled()) {
            return;
        }

        $mail = app(Settings::class)->group('mail');

        if (config('qalam.demo.enabled')) {
            $mail = array_intersect_key($mail, array_flip(['from_address', 'from_name']));
        }

        if (($mail['mailer'] ?? null) === 'smtp' && filled($mail['host'] ?? null)) {
            try {
                $password = filled($mail['password'] ?? null) ? Crypt::decryptString($mail['password']) : null;
            } catch (Throwable) {
                $password = null;
            }

            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => $mail['host'],
                'mail.mailers.smtp.port' => (int) ($mail['port'] ?? 587),
                'mail.mailers.smtp.scheme' => ($mail['encryption'] ?? 'tls') === 'ssl' ? 'smtps' : 'smtp',
                'mail.mailers.smtp.username' => $mail['username'] ?? null,
                'mail.mailers.smtp.password' => $password,
            ]);
        } elseif (($mail['mailer'] ?? null) === 'mail') {
            config(['mail.default' => 'sendmail']);
        }

        if (filled($mail['from_address'] ?? null)) {
            config([
                'mail.from.address' => $mail['from_address'],
                'mail.from.name' => $mail['from_name'] ?? app(Settings::class)->get('general.site_title', config('app.name')),
            ]);
        }
    }
}
