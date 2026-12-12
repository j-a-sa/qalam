<?php

namespace QalamSocialShare\Auto;

use App\Core\Settings\SiteIdentity;
use App\Models\Post;
use App\Themes\ViewData;
use Illuminate\Support\Str;
use QalamSocialShare\Auto\Channels\Channel;
use QalamSocialShare\Plugin;

/**
 * Turns a post into the message for one network: fills the template's placeholders, then makes it fit
 * the network's limit by dropping hashtags from the end, then shortening the excerpt, then the title.
 * The link is never cut.
 */
final class Composer
{
    public const PLACEHOLDERS = ['{title}', '{excerpt}', '{link}', '{hashtags}', '{site}'];

    public const CUSTOM_MAX = 2000;

    public static function forPost(Post $post, Channel $channel, Plugin $plugin, ?string $custom = null, string $delivery = ''): Message
    {
        $post->loadMissing(['tags', 'featuredMedia']);

        $max = max(0, min(10, (int) $plugin->setting('hashtags_max', 4)));
        $hashtags = $max > 0 ? Text::hashtags($post->tags->pluck('name'), $max) : [];
        $excerpt = trim((string) ($post->excerpt ?: $post->meta_description ?: Str::words(ViewData::summaryText($post), 30)));
        $excerpt = Text::cut(trim((string) preg_replace('/\s+/u', ' ', $excerpt)), 300);
        $link = ViewData::postUrl($post);
        $site = SiteIdentity::title($post->locale);
        $title = trim((string) $post->title);

        $template = trim((string) $custom) !== '' ? self::custom((string) $custom) : self::template($channel, $plugin);
        $text = self::fit($channel, $template, ['title' => $title, 'excerpt' => $excerpt, 'link' => $link, 'hashtags' => $hashtags, 'site' => $site]);

        return new Message(
            text: $text,
            link: $link,
            title: $title,
            excerpt: $excerpt,
            hashtags: $hashtags,
            site: $site,
            locale: (string) $post->locale,
            image: $post->featuredMedia?->isImage() ? $post->featuredMedia : null,
            postId: (int) $post->getKey(),
            type: (string) $post->type,
            publishedAt: $post->published_at?->toIso8601String(),
            delivery: $delivery,
        );
    }

    public static function test(Channel $channel): Message
    {
        $site = SiteIdentity::title();
        $link = url('/');
        $title = (string) __('qalam-social-share::auto.test.title', ['site' => $site]);
        $text = self::fit($channel, "{title}\n\n{link}", ['title' => $title, 'excerpt' => '', 'link' => $link, 'hashtags' => [], 'site' => $site]);

        return new Message(text: $text, link: $link, title: $title, excerpt: '', hashtags: [], site: $site, locale: app()->getLocale(), delivery: 'test|'.Str::random(24), test: true);
    }

    public static function template(Channel $channel, Plugin $plugin): string
    {
        $stored = trim((string) $plugin->setting('template_'.$channel->key(), ''));

        return $stored !== '' ? self::custom($stored) : $channel->template();
    }

    /** An editor's own text. A message without the link placeholder still ends with the link. */
    public static function custom(string $text): string
    {
        $text = mb_substr(trim(str_replace(["\r\n", "\r"], "\n", $text)), 0, self::CUSTOM_MAX);

        return str_contains($text, '{link}') ? $text : $text."\n\n{link}";
    }

    /**
     * @param  array{title: string, excerpt: string, link: string, hashtags: list<string>, site: string}  $vars
     */
    public static function fit(Channel $channel, string $template, array $vars): string
    {
        $limit = $channel->limit();
        $over = fn (string $text) => $channel->length($text) - $limit;
        $text = self::render($template, $vars);

        while ($over($text) > 0 && $vars['hashtags'] !== []) {
            array_pop($vars['hashtags']);
            $text = self::render($template, $vars);
        }

        foreach (['excerpt', 'title'] as $field) {
            for ($i = 0; $i < 60 && ($excess = $over($text)) > 0 && $vars[$field] !== '' && str_contains($template, '{'.$field.'}'); $i++) {
                $vars[$field] = Text::cut($vars[$field], mb_strlen($vars[$field]) - $excess - 1);
                $text = self::render($template, $vars);
            }
        }

        if ($over($text) <= 0) {
            return $text;
        }

        $link = $vars['link'];
        $body = trim(str_replace($link, '', $text));

        for ($i = 0; $i < 60 && $body !== '' && ($excess = $over(trim($body."\n\n".$link))) > 0; $i++) {
            $body = Text::cut($body, mb_strlen($body) - $excess - 1);
        }

        return trim($body."\n\n".$link);
    }

    /** @param  array{title: string, excerpt: string, link: string, hashtags: list<string>, site: string}  $vars */
    public static function render(string $template, array $vars): string
    {
        $text = strtr(str_replace(["\r\n", "\r"], "\n", $template), [
            '{title}' => $vars['title'],
            '{excerpt}' => $vars['excerpt'],
            '{link}' => $vars['link'],
            '{hashtags}' => implode(' ', $vars['hashtags']),
            '{site}' => $vars['site'],
        ]);

        $lines = array_map(fn (string $line) => trim((string) preg_replace('/[ \t]{2,}/', ' ', $line)), explode("\n", $text));

        return trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));
    }
}
