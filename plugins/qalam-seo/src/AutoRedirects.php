<?php

namespace QalamSeo;

use App\Models\Post;
use App\Themes\ViewData;
use Illuminate\Support\Facades\DB;
use QalamSeo\Models\Redirect;
use Throwable;

/**
 * When a published post or page gets a new address (slug, type or language), visitors and search
 * engines that still use the old one are sent to the new one with a 301, so rankings and links keep
 * working. Older rules that pointed at the old address are moved along, so there are no chains, and a
 * rule that would now send the new address elsewhere is switched off (kept, so an admin can see it).
 * When a post is deleted or unpublished, rules that sent visitors to it are removed. Other plugins'
 * pages (store products, portfolio projects) get the same through the url.moved / url.arrived / url.gone
 * hooks that App\Core\Content\Addresses fires.
 */
final class AutoRedirects
{
    public static function record(Post $post): void
    {
        if ($post->status !== Post::PUBLISHED) {
            if ($post->getOriginal('status') === Post::PUBLISHED && $post->wasChanged('status')) {
                self::forget($post);
            }

            return;
        }

        if ($post->wasRecentlyCreated || $post->wasChanged(['status', 'slug', 'type', 'locale'])) {
            self::arrived(ViewData::postUrl($post));
        }

        if ($post->getOriginal('status') !== Post::PUBLISHED || ! $post->wasChanged(['slug', 'type', 'locale'])) {
            return;
        }

        $before = $post->replicate();
        $before->forceFill(['slug' => $post->getOriginal('slug'), 'type' => $post->getOriginal('type'), 'locale' => $post->getOriginal('locale')]);
        self::moved(ViewData::postUrl($before), ViewData::postUrl($post));
    }

    /** A page moved from one address to another (a post, a store product, a portfolio project). */
    public static function moved(string $from, string $to): void
    {
        try {
            $newUrl = self::rawPath($to);
            $old = Redirect::normalize(self::rawPath($from));
            $new = Redirect::normalize($newUrl);

            if ($old === $new || $old === '/' || $newUrl === '') {
                return;
            }

            DB::transaction(function () use ($old, $new, $newUrl) {
                Redirect::query()->where('status', '!=', 410)->get()
                    ->filter(fn (Redirect $rule) => self::local((string) $rule->to_url) && Redirect::normalize(self::rawPath((string) $rule->to_url)) === $old)
                    ->each(fn (Redirect $rule) => Redirect::normalize((string) $rule->from_path) === $new ? $rule->delete() : $rule->update(['to_url' => $newUrl]));

                Redirect::query()->updateOrCreate(['from_path' => $old], ['to_url' => $newUrl, 'status' => 301, 'is_active' => true]);
            });
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** The post is gone from its address: rules that sent visitors there would only lead to a missing page. */
    public static function forget(Post $post): void
    {
        $before = $post->replicate();
        $before->forceFill(['slug' => $post->getOriginal('slug') ?? $post->slug, 'type' => $post->getOriginal('type') ?? $post->type, 'locale' => $post->getOriginal('locale') ?? $post->locale]);
        self::gone(ViewData::postUrl($before));
    }

    /** A page now lives at this address: an admin's rule that sent it elsewhere is switched off (kept). */
    public static function arrived(string $url): void
    {
        try {
            $live = Redirect::normalize(self::rawPath($url));

            if ($live !== '/') {
                Redirect::query()->where('from_path', $live)->where('is_active', true)->get()->each(fn (Redirect $rule) => $rule->update(['is_active' => false]));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Nothing lives at this address any more. */
    public static function gone(string $url): void
    {
        try {
            $live = Redirect::normalize(self::rawPath($url));

            if ($live === '/') {
                return;
            }

            Redirect::query()->where('status', '!=', 410)->get()
                ->filter(fn (Redirect $rule) => self::local((string) $rule->to_url) && Redirect::normalize(self::rawPath((string) $rule->to_url)) === $live)
                ->each->delete();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** A rule target on this site (a path, or an address on the site's own host); rules to other sites are left alone. */
    private static function local(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return $host === null || $host === false || mb_strtolower($host) === mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    private static function rawPath(string $url): string
    {
        return (string) (parse_url($url, PHP_URL_PATH) ?? '');
    }
}
