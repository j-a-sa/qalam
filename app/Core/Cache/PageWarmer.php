<?php

declare(strict_types=1);

namespace App\Core\Cache;

use App\Models\Post;
use App\Plugins\Hooks;
use App\Themes\Reading;
use App\Themes\ViewData;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Renders pages into the page cache before a visitor asks for them. A change to a post queues only
 * the pages that show it (the post, the home page, its categories and tags, the posts page, its parent);
 * the scheduler then visits a few each minute. Visits run as an anonymous request inside this
 * process, so they need no loopback HTTP and work on any host.
 */
final class PageWarmer
{
    public const QUEUE = 'qalam.page_warm.queue';

    public const MAX_QUEUE = 500;

    public const PER_TICK = 20;

    public const USER_AGENT = 'QalamCacheWarmer/2.0';

    /** @return list<string> */
    public static function affectedUrls(Post $post): array
    {
        $urls = [ViewData::link('/', $post->locale), url('/')];

        if ($post->status === Post::PUBLISHED) {
            array_unshift($urls, ViewData::postUrl($post));
        }

        try {
            if ($post->type === Post::TYPE_POST) {
                foreach ($post->categories()->get(['categories.id', 'categories.slug']) as $category) {
                    $urls[] = ViewData::link('/category/'.rawurlencode($category->slug), $post->locale);
                }

                foreach ($post->tags()->get(['tags.id', 'tags.slug']) as $tag) {
                    $urls[] = ViewData::link('/tag/'.rawurlencode($tag->slug), $post->locale);
                }

                if (($postsPage = Reading::postsPageId()) && ($page = Post::query()->find($postsPage))) {
                    $urls[] = ViewData::postUrl($page);
                }
            }

            if ($post->parent_id && ($parent = Post::query()->find($post->parent_id))) {
                $urls[] = ViewData::postUrl($parent);
            }
        } catch (Throwable $e) {
            report($e);
        }

        $urls = (array) Hooks::applyTypedFilters('array', 'page_cache.warm_urls', array_values(array_unique($urls)), $post);

        return array_values(array_unique(array_filter($urls, 'is_string')));
    }

    /** @return list<string> */
    public static function queue(): array
    {
        return array_values(array_filter((array) Cache::get(self::QUEUE, []), 'is_string'));
    }

    /** Adds addresses to the front of the queue (the newest change first), keeping at most MAX_QUEUE. */
    public static function enqueue(array $urls): void
    {
        $base = rtrim(url('/'), '/');
        $urls = array_filter($urls, fn ($url) => is_string($url) && str_starts_with($url, $base));

        if ($urls === []) {
            return;
        }

        Cache::forever(self::QUEUE, array_slice(array_values(array_unique(array_merge($urls, self::queue()))), 0, self::MAX_QUEUE));
    }

    /** Visits up to $limit queued addresses; returns how many are now cached. */
    public static function tick(int $limit = self::PER_TICK): int
    {
        $queue = self::queue();

        if ($queue === []) {
            return 0;
        }

        $batch = array_splice($queue, 0, max(1, $limit));
        Cache::forever(self::QUEUE, $queue);
        $done = 0;

        foreach ($batch as $url) {
            $done += self::visit($url) ? 1 : 0;
        }

        return $done;
    }

    /** Renders one address unless it already has a copy fresh for five more minutes. */
    public static function visit(string $url): bool
    {
        if (app(PageCache::class)->has($url, 300)) {
            return true;
        }

        $response = self::dispatch($url);

        return $response !== null && $response->getStatusCode() === 200;
    }

    public static function dispatch(string $url): ?Response
    {
        $app = app();
        $previous = $app->bound('request') ? $app['request'] : null;
        $locale = $app->getLocale();
        $parts = parse_url($url);
        $request = Request::create($url, 'GET', [], [], [], array_filter([
            'HTTP_HOST' => ($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : ''),
            'HTTPS' => ($parts['scheme'] ?? '') === 'https' ? 'on' : null,
            'HTTP_USER_AGENT' => self::USER_AGENT,
            'HTTP_ACCEPT_ENCODING' => 'br, gzip',
        ]));

        Auth::forgetGuards();

        try {
            $kernel = $app->make(Kernel::class);
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);

            return $response;
        } catch (Throwable $e) {
            report($e);

            return null;
        } finally {
            Auth::forgetGuards();

            if ($previous) {
                $app->instance('request', $previous);
            }

            $app->setLocale($locale);
        }
    }
}
