<?php

declare(strict_types=1);

namespace App\Core\Cache;

final class PageCacheServer
{
    public const TTL = 3600;

    /** How long an expired copy may still be sent while the page is rendered afresh behind it. */
    public const STALE = 86400;

    /** Seconds an expired copy counts as fresh again once one request has started refreshing it. */
    public const REFRESH_WINDOW = 60;

    /** Signed-in visitors (and a visitor with a message waiting after a form) carry one of these: they skip the page cache. */
    public const BYPASS_COOKIES = ['qalam_auth', 'qalam_nocache', 'qalam_theme_preview'];

    /** Compressed copies stored next to each page, best first. */
    public const ENCODINGS = ['br' => '.br', 'gzip' => '.gz'];

    public const ALLOWED_QUERY = ['page'];

    /** True once an expired copy was sent and this request goes on to render the page afresh: Laravel must not answer again. */
    public static bool $refreshing = false;

    public const TRACKING_QUERY = ['fbclid', 'gclid', 'gbraid', 'wbraid', 'dclid', 'msclkid', 'ttclid', 'twclid', 'sccid', 'igshid', 'li_fat_id', 'mc_cid', 'mc_eid', '_ga', '_gl'];

    public static function directory(string $basePath): string
    {
        // Parallel test processes (TEST_TOKEN) each get their own folder; production never sets it.
        $token = getenv('TEST_TOKEN');

        return $basePath.'/storage/framework/page-cache'.($token !== false && $token !== '' ? '-'.$token : '');
    }

    public static function key(string $host, string $uri): string
    {
        return sha1(strtolower($host).'|'.self::untrackedUri($uri));
    }

    public static function isTracking(string $name): bool
    {
        $name = strtolower($name);

        return str_starts_with($name, 'utm_') || in_array($name, self::TRACKING_QUERY, true);
    }

    public static function untrackedUri(string $uri): string
    {
        $mark = strpos($uri, '?');

        if ($mark === false) {
            return $uri;
        }

        $kept = array_filter(explode('&', substr($uri, $mark + 1)), fn (string $pair) => $pair !== '' && ! self::isTracking(rawurldecode(explode('=', $pair, 2)[0])));

        return substr($uri, 0, $mark).($kept === [] ? '' : '?'.implode('&', $kept));
    }

    public static function path(string $basePath, string $key): string
    {
        return self::directory($basePath).'/'.substr($key, 0, 2).'/'.$key.'.html';
    }

    public static function isCacheable(string $method, array $cookies, array $query): bool
    {
        if (! in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
            return false;
        }

        foreach (array_keys($cookies) as $name) {
            if (in_array((string) $name, self::BYPASS_COOKIES, true) || str_starts_with((string) $name, 'remember_')) {
                return false;
            }
        }

        // Only a plain page number: "?page=01", "?page=x" or "?page[]=" would each be another copy of the same page.
        if (array_key_exists('page', $query) && ! (is_string($query['page']) && preg_match('/^[1-9][0-9]{0,5}$/', $query['page']))) {
            return false;
        }

        return array_diff(array_filter(array_map('strval', array_keys($query)), fn (string $name) => ! self::isTracking($name)), self::ALLOWED_QUERY) === [];
    }

    /**
     * The browser's copy is current when its ETag (file time and size) matches. Without an ETag, its
     * Last-Modified must be at least the file's time: a browser sends back exactly the time it was given.
     */
    public static function notModified(?string $since, int $modified, ?string $ifNoneMatch = null, ?string $etag = null): bool
    {
        if (is_string($ifNoneMatch) && $ifNoneMatch !== '') {
            return $etag !== null && in_array($etag, array_map('trim', explode(',', $ifNoneMatch)), true);
        }

        $time = is_string($since) && $since !== '' ? strtotime($since) : false;

        return $time !== false && $time >= $modified;
    }

    public static function etag(int $modified, int $size): string
    {
        return '"'.dechex($modified).'-'.dechex($size).'"';
    }

    /** The stored copies of a page: the HTML and its compressed twins. */
    public static function copies(string $file): array
    {
        return array_merge([$file], array_map(fn (string $suffix) => $file.$suffix, array_values(self::ENCODINGS)));
    }

    /** The best compressed copy the browser accepts, or null for the plain HTML. */
    public static function encoding(?string $acceptEncoding, string $file): ?string
    {
        $accepted = [];

        foreach (explode(',', strtolower((string) $acceptEncoding)) as $part) {
            $pieces = array_map('trim', explode(';', $part));
            $quality = 1.0;

            foreach (array_slice($pieces, 1) as $parameter) {
                if (str_starts_with($parameter, 'q=')) {
                    $quality = (float) substr($parameter, 2);
                }
            }

            if ($pieces[0] !== '' && $quality > 0) {
                $accepted[$pieces[0]] = true;
            }
        }

        foreach (self::ENCODINGS as $encoding => $suffix) {
            if ((isset($accepted[$encoding]) || isset($accepted['*'])) && is_file($file.$suffix)) {
                return $encoding;
            }
        }

        return null;
    }

    /** Whether this server can send the answer and keep running to refresh an expired copy. */
    public static function canFinishEarly(): bool
    {
        return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
    }

    /** Security headers the site sends on its pages (CSP, HSTS, frame rules...), replayed on cache hits. */
    public const SECURITY_HEADERS = ['X-Frame-Options', 'Content-Security-Policy', 'Content-Security-Policy-Report-Only', 'Strict-Transport-Security',
        'Permissions-Policy', 'Referrer-Policy', 'Cross-Origin-Opener-Policy'];

    public static function headersPath(string $basePath): string
    {
        return self::directory($basePath).'.headers.json';
    }

    public static function blockListPath(string $basePath): string
    {
        return $basePath.'/storage/framework/qalam-blocked.json';
    }

    /**
     * Whether a site block list (written by the security plugin) may cover this visitor. Every
     * address the request names is checked, so a blocked visitor never gets a cached page and
     * reaches the application, which decides with the trusted address.
     */
    public static function blocked(string $basePath, array $server): bool
    {
        $list = json_decode((string) @file_get_contents(self::blockListPath($basePath)), true);

        if (! is_array($list) || ($list['ips'] ?? []) === [] && ($list['countries'] ?? []) === []) {
            return false;
        }

        $country = strtoupper(trim((string) ($server['HTTP_CF_IPCOUNTRY'] ?? '')));

        if ($country !== '' && in_array($country, (array) ($list['countries'] ?? []), true)) {
            return true;
        }

        $addresses = array_filter(array_map('trim', array_merge(
            [(string) ($server['REMOTE_ADDR'] ?? ''), (string) ($server['HTTP_CF_CONNECTING_IP'] ?? '')],
            explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '')),
        )));

        foreach ($addresses as $address) {
            foreach ((array) ($list['ips'] ?? []) as $range) {
                if (is_string($range) && self::inRange($address, $range)) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function inRange(string $ip, string $range): bool
    {
        [$subnet, $bits] = array_pad(explode('/', $range, 2), 2, null);
        $ip = preg_match('/^::ffff:(\d{1,3}(\.\d{1,3}){3})$/i', $ip, $m) ? $m[1] : $ip;
        $a = @inet_pton($ip);
        $b = @inet_pton((string) $subnet);

        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return false;
        }

        $bits = $bits === null ? strlen($a) * 8 : (int) $bits;
        $bytes = intdiv($bits, 8);

        if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
            return false;
        }

        $rest = $bits % 8;

        return $rest === 0 || ((ord($a[$bytes]) ^ ord($b[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0;
    }

    /**
     * Sends the stored copy of this address when there is one. A copy past TTL but within STALE is still
     * sent where the server can finish the answer early: the visitor gets it at once and this request
     * then renders the page afresh behind it (stale-while-revalidate). Other requests meanwhile keep
     * getting the old copy for REFRESH_WINDOW seconds, so only one of them does the work.
     */
    public static function serve(string $basePath): bool
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $host = $_SERVER['HTTP_HOST'] ?? '';

        if (! self::isCacheable($method, $_COOKIE, $_GET)) {
            return false;
        }

        if (self::blocked($basePath, $_SERVER)) {
            return false;
        }

        $file = self::path($basePath, self::key($host, $uri));
        $modified = is_file($file) ? (int) filemtime($file) : 0;
        $refresh = false;

        if ($modified < time() - self::TTL) {
            if ($modified < time() - self::TTL - self::STALE || ! self::canFinishEarly()) {
                return false;
            }

            @touch($file, time() - self::TTL + self::REFRESH_WINDOW);
            $refresh = true;
        }

        $encoding = self::encoding($_SERVER['HTTP_ACCEPT_ENCODING'] ?? null, $file);
        $body = $encoding === null ? $file : $file.self::ENCODINGS[$encoding];
        $size = (int) @filesize($body);

        header('Content-Type: text/html; charset=UTF-8');
        header('X-Qalam-Cache: '.($refresh ? 'STALE' : 'HIT'));
        header('Cache-Control: no-cache');
        header('Vary: Accept-Encoding');
        header('Last-Modified: '.gmdate('D, d M Y H:i:s', $modified).' GMT');
        header('ETag: '.($etag = self::etag($modified, $size)));
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: object-src 'none'; base-uri 'self'");

        if ($encoding !== null) {
            header('Content-Encoding: '.$encoding);
        }

        $site = json_decode((string) @file_get_contents(self::headersPath($basePath)), true);

        foreach (is_array($site['headers'] ?? null) ? $site['headers'] : [] as $name => $value) {
            if (in_array($name, self::SECURITY_HEADERS, true) && is_string($value) && ! preg_match('/[\r\n]/', $value)) {
                header($name.': '.$value);
            }
        }

        if (($site['powered_by'] ?? true) && str_contains((string) @file_get_contents($file, false, null, 0, 8192), '<meta name="generator" content="Qalam')) {
            header('X-Powered-By: Qalam');
        }

        if (self::notModified($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? null, $modified, $_SERVER['HTTP_IF_NONE_MATCH'] ?? null, $etag)) {
            http_response_code(304);
        } else {
            header('Content-Length: '.$size);

            if (strtoupper($method) !== 'HEAD') {
                readfile($body);
            }
        }

        if (! $refresh) {
            return true;
        }

        function_exists('fastcgi_finish_request') ? fastcgi_finish_request() : litespeed_finish_request();
        ob_start(static fn () => '');
        self::$refreshing = true;

        return false;
    }
}
