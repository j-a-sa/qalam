<?php

namespace QalamCookieConsent;

use App\Models\Post;
use App\Themes\ViewData;
use DOMDocument;
use DOMElement;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

final class Scanner
{
    public const PAGES = 10;

    public const TIMEOUT = 8;

    public const REDIRECTS = 3;

    private const RUNNABLE = ['', 'text/javascript', 'application/javascript', 'module', 'text/ecmascript', 'application/ecmascript'];

    /** Scans the home page and up to nine published pages and posts, stores the result and returns it. */
    public static function run(): array
    {
        $cookies = [];
        $trackers = [];
        $pages = [];
        $warnings = [];

        foreach (self::urls() as $url) {
            $response = self::fetch($url);

            if ($response === null) {
                $warnings[] = ['key' => 'unreachable', 'params' => ['url' => $url]];

                continue;
            }

            $pages[] = $url;

            foreach (self::cookieNames($response) as $name) {
                $cookies[$name]['header'] = true;
            }

            foreach (self::sources($response->body(), $url) as $source) {
                $tracker = Catalogue::tracker($source['src']);

                if ($tracker === null) {
                    continue;
                }

                $trackers[] = $tracker + ['src' => mb_substr($source['src'], 0, 300), 'page' => $url, 'tag' => $source['tag'], 'gated' => $source['gated'], 'gated_as' => $source['gated_as']];

                foreach (Catalogue::cookiesOf($tracker['key']) as $entry) {
                    $cookies[$entry['name']]['script'] = true;
                }
            }
        }

        $result = [
            'scanned_at' => now()->toIso8601String(),
            'pages' => $pages,
            'cookies' => array_values(array_map(fn (string $name, array $sources) => ['name' => $name, 'sources' => array_keys($sources)], array_keys($cookies), $cookies)),
            'trackers' => $trackers,
            'warnings' => array_merge(self::warnings($trackers), $warnings),
        ];

        Store::saveResult($result);

        return $result;
    }

    /** @return list<string> The home page, then the latest published pages and posts on the site's own host. */
    public static function urls(): array
    {
        $urls = [self::home()];
        $posts = Post::query()->published()->whereIn('type', [Post::TYPE_PAGE, Post::TYPE_POST])
            ->orderByRaw('case when type = ? then 0 else 1 end', [Post::TYPE_PAGE])->latest('published_at')
            ->limit(self::PAGES * 3)->get();

        foreach ($posts as $post) {
            $url = ViewData::postUrl($post);

            if (self::internal($url) && ! in_array($url, $urls, true)) {
                $urls[] = $url;
            }

            if (count($urls) >= self::PAGES) {
                break;
            }
        }

        return $urls;
    }

    public static function home(): string
    {
        return rtrim(url('/'), '/').'/';
    }

    public static function internal(string $url): bool
    {
        $site = parse_url(self::home());
        $target = parse_url($url);

        return in_array(strtolower((string) ($target['scheme'] ?? '')), ['http', 'https'], true)
            && strtolower((string) ($target['host'] ?? '')) === strtolower((string) ($site['host'] ?? ''))
            && ($target['port'] ?? null) === ($site['port'] ?? null);
    }

    /** Follows only redirects that stay on the site's own host. */
    private static function fetch(string $url): ?Response
    {
        for ($hop = 0; $hop <= self::REDIRECTS; $hop++) {
            if (! self::internal($url)) {
                return null;
            }

            try {
                $response = Http::withoutRedirecting()->timeout(self::TIMEOUT)->connectTimeout(3)
                    ->withHeaders(['User-Agent' => 'QalamCookieScanner/1.0', 'Accept' => 'text/html'])
                    ->get($url);
            } catch (Throwable) {
                return null;
            }

            if ($response->redirect()) {
                $location = (string) $response->header('Location');
                $url = str_starts_with($location, '/') && ! str_starts_with($location, '//') ? rtrim(self::home(), '/').$location : $location;

                continue;
            }

            return $response->successful() ? $response : null;
        }

        return null;
    }

    /** @return list<string> */
    public static function cookieNames(Response $response): array
    {
        $names = [];

        foreach ($response->toPsrResponse()->getHeader('Set-Cookie') as $line) {
            $name = trim(strstr((string) $line, '=', true) ?: '');

            if ($name !== '' && preg_match(Store::NAME, $name)) {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * External script and frame sources on a page, with how each one is held back. Inline scripts
     * count by the addresses they load; an inline script that asks window.qalamConsent first is gated.
     *
     * @return list<array{src: string, tag: string, gated: bool, gated_as: ?string}>
     */
    public static function sources(string $html, string $page): array
    {
        if (trim($html) === '') {
            return [];
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $found = [];

        foreach ($dom->getElementsByTagName('script') as $script) {
            $gatedAs = self::gatedAs($script);
            $type = strtolower(trim(explode(';', $script->getAttribute('type'))[0]));

            if ($gatedAs === null && ! in_array($type, self::RUNNABLE, true)) {
                continue;
            }

            $src = trim($script->getAttribute('src'));

            if ($src !== '') {
                $found[] = ['src' => self::absolute($src, $page), 'tag' => 'script', 'gated' => $gatedAs !== null, 'gated_as' => $gatedAs];

                continue;
            }

            $text = (string) $script->textContent;

            if ($gatedAs === null && str_contains($text, 'qalamConsent')) {
                $gatedAs = 'script';
            }

            preg_match_all('~(?:https?:)?//[a-z0-9][a-z0-9.-]*\.[a-z]{2,}(?:/[^\s\'"\\\\)<>]*)?~i', $text, $matches);

            foreach (array_unique($matches[0]) as $address) {
                $found[] = ['src' => self::absolute($address, $page), 'tag' => 'inline', 'gated' => $gatedAs !== null, 'gated_as' => $gatedAs];
            }
        }

        foreach ($dom->getElementsByTagName('iframe') as $frame) {
            $src = trim($frame->getAttribute('src'));

            if ($src !== '') {
                $found[] = ['src' => self::absolute($src, $page), 'tag' => 'iframe', 'gated' => false, 'gated_as' => null];
            }
        }

        return $found;
    }

    private static function gatedAs(DOMElement $script): ?string
    {
        if (strtolower(trim($script->getAttribute('type'))) !== 'text/plain' || ! $script->hasAttribute('data-qalam-consent')) {
            return null;
        }

        return mb_substr(trim($script->getAttribute('data-qalam-consent')), 0, 40) ?: 'script';
    }

    private static function absolute(string $src, string $page): string
    {
        if (str_starts_with($src, '//')) {
            return 'https:'.$src;
        }

        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $src)) {
            return $src;
        }

        $base = parse_url($page);

        return ($base['scheme'] ?? 'https').'://'.($base['host'] ?? '').(isset($base['port']) ? ':'.$base['port'] : '').'/'.ltrim($src, '/');
    }

    /** @return list<array{key: string, params: array}> */
    public static function warnings(array $trackers): array
    {
        $before = [];
        $wrong = [];

        foreach ($trackers as $tracker) {
            if ($tracker['category'] === 'necessary') {
                continue;
            }

            if (! $tracker['gated']) {
                $before[$tracker['provider']]['pages'][$tracker['page']] = true;

                continue;
            }

            if ($tracker['key'] !== 'google-tag-manager' && in_array($tracker['gated_as'], Plugin::CATEGORIES, true) && $tracker['gated_as'] !== $tracker['category']) {
                $wrong[$tracker['provider']] = ['provider' => $tracker['provider'], 'category' => $tracker['category'], 'gated_as' => $tracker['gated_as']];
            }
        }

        $warnings = [];

        foreach ($before as $provider => $data) {
            $warnings[] = ['key' => 'before_consent', 'params' => ['provider' => $provider, 'count' => count($data['pages']), 'page' => array_key_first($data['pages'])]];
        }

        foreach ($wrong as $params) {
            $warnings[] = ['key' => 'wrong_category', 'params' => $params];
        }

        return $warnings;
    }
}
