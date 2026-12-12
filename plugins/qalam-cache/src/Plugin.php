<?php

namespace QalamCache;

use App\Models\Post;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Themes\ViewData;
use Illuminate\Cache\Events\CacheFlushed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use QalamCache\Filament\CachePage;
use Symfony\Component\HttpFoundation\Response;

class Plugin extends BasePlugin
{
    public const REBUILD = 'qalam-cache:rebuild';

    public function register(): void
    {
        Hooks::filter('theme.html', fn (string $html) => Optimizer::html($html, Config::get()), 90);
        Hooks::filter('frontend.response', fn (Response $response) => $this->cdn($response), 30);
        Hooks::filter('head.tags', fn ($tags) => Cdn::preconnect((string) $tags), 50);
        Hooks::filter('page_cache.store', fn (bool $store, Request $request) => $store && ! Config::matches('/'.$request->path()), 20);
        Hooks::action('post.saved', fn (Post $post) => $this->contentChanged($post));
        Hooks::action('post.deleted', fn (Post $post) => $this->contentChanged($post));

        // "Clear all caches" (Maintenance & Tools), `artisan cache:clear` and updates empty the cache
        // store, which also drops the warm-up queue and the rebuild flag, while the page cache is
        // flushed with it. Ask the scheduler to queue every sitemap URL again (within a minute).
        // "cache:cleared" is dispatched by the cache:clear command after a successful clear;
        // CacheFlushed covers code that flushes the store directly (when it has an event dispatcher).
        Event::listen(['cache:cleared', CacheFlushed::class], fn () => Cache::forever(self::REBUILD, true));
    }

    public function boot(): void
    {
        if (! request()->is('admin', 'admin/*', 'livewire*')) {
            Cdn::applyToUploads();
        }
    }

    public function cdn(Response $response): Response
    {
        $content = $response->getContent();

        if (is_string($content) && $content !== '' && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->setContent(Cdn::html($content));
        }

        return $response;
    }

    public function adminPages(): array
    {
        return [CachePage::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(function () {
            if (Cache::pull(self::REBUILD)) {
                Warmer::enqueueAll();
            }

            Warmer::tick(max(1, min(60, (int) Config::get()['warm_per_minute'])));
        })->everyMinute()->name('qalam-cache:warm')->withoutOverlapping(5);

        // Only refill an idle queue: resetting it every hour meant URLs past what one hour
        // of warming covers were never reached on larger sites.
        $schedule->call(fn () => Config::get()['auto_warm'] && Warmer::queue() === [] ? Warmer::enqueueAll() : null)->hourly()->name('qalam-cache:rewarm');

        $schedule->call(fn () => Config::get()['db_cleanup_weekly'] ? DatabaseCleanup::run() : null)->weeklyOn(0, '03:41')->name('qalam-cache:db-cleanup')->withoutOverlapping();
    }

    public function contentChanged(Post $post): void
    {
        $config = Config::get();

        if ($config['cf_on_change'] && Cloudflare::fromConfig()) {
            // Work out the URLs now (the post may be gone later) but call Cloudflare after the
            // response is sent, so saving a post never waits on the API.
            $urls = $this->purgeUrls($post);
            app()->terminating(fn () => Cloudflare::fromConfig()?->purgeFiles($urls));
        }
    }

    /** Every public URL that shows the post (as Qalam warms them after a change), plus the feed and sitemap. */
    public function purgeUrls(Post $post): array
    {
        return array_values(array_unique(array_merge(
            [ViewData::postUrl($post)],
            \App\Core\Cache\PageWarmer::affectedUrls($post),
            [url('/feed'), url('/sitemap.xml')],
        )));
    }
}
