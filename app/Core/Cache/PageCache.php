<?php

declare(strict_types=1);

namespace App\Core\Cache;

use App\Plugins\Hooks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

class PageCache implements \App\Contracts\PageCacheStore
{
    public function shouldStore(Request $request, Response $response): bool
    {
        // A HEAD response has no body: storing it would serve an empty page to every visitor.
        return $request->isMethod('GET')
            && $response->getStatusCode() === 200
            && (string) $response->getContent() !== ''
            && in_array(strtolower($request->getHttpHost()), $this->hosts(), true)
            && ! $request->user()
            && ! $request->cookies->has((string) config('session.cookie'))
            && ! $request->attributes->get('qalam.no_cache')
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && PageCacheServer::isCacheable($request->method(), $request->cookies->all(), $request->query->all())
            // ?page only means something on listings; elsewhere every value would be another cache file.
            && (! $request->query->has('page') || $request->attributes->get('qalam.paginated'))
            && self::isCanonicalPath($request->getRequestUri())
            && (bool) Hooks::applyFilters('page_cache.store', true, $request, $response);
    }

    /**
     * Slugs match without regard to case or percent-encoding, so /blog/ABOUT and /blog/%61bout open the same
     * page; only the plain spelling (lowercase, non-ASCII encoded with upper-case hex, nothing else encoded)
     * is stored, otherwise every spelling would be one more cache file.
     */
    public static function isCanonicalPath(string $uri): bool
    {
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $canonical = implode('/', array_map(fn (string $segment) => rawurlencode(mb_strtolower(rawurldecode($segment))), explode('/', $path)));

        return $path === $canonical;
    }

    /**
     * Only the site's own address (and its www / non-www twin) is stored. Any other Host header would
     * otherwise write one more copy of every page, which a stranger could repeat until the disk is full.
     */
    public function hosts(): array
    {
        $url = parse_url((string) config('app.url'));
        $host = strtolower((string) ($url['host'] ?? ''));

        if ($host === '') {
            return [];
        }

        $port = isset($url['port']) ? ':'.$url['port'] : '';
        $twin = str_starts_with($host, 'www.') ? substr($host, 4) : 'www.'.$host;

        return array_values(array_unique(array_map('strtolower', array_filter(
            (array) Hooks::applyFilters('page_cache.hosts', [$host.$port, $twin.$port]),
            'is_string',
        ))));
    }

    /**
     * Keeps a generated document (sitemap, feed) for an hour. The key includes the flush generation,
     * so anything that empties the page cache also retires it. Only anonymous visitors share it;
     * signed-in users, other hosts and query strings get a fresh copy. The address is left out of the
     * key, so spellings like "/sitemap.xml//" cannot add entries.
     */
    public function remember(Request $request, string $name, \Closure $build): string
    {
        $host = strtolower($request->getHttpHost());

        $anonymous = ! $request->user()
            && ! $request->cookies->has((string) config('session.cookie'))
            && ! $request->attributes->get('qalam.no_cache')
            && PageCacheServer::isCacheable($request->method(), $request->cookies->all(), []);

        if (! $anonymous || $request->query->count() > 0 || ! in_array($host, $this->hosts(), true)) {
            return $build();
        }

        return (string) app(ObjectCache::class)->remember('documents', [$name, $host, app()->getLocale()], PageCacheServer::TTL, $build);
    }

    /**
     * Removes the cached copies of one address (e.g. a post after a comment was approved). The
     * generation changes too, so a render that started before the change does not write it back.
     */
    public function forget(string $uri): void
    {
        $this->renew();

        foreach ($this->hosts() as $host) {
            $this->unlink(PageCacheServer::path(base_path(), PageCacheServer::key($host, $uri)));
        }

        Hooks::doAction('cache.page.forgotten', $uri);
    }

    /** Removes the stored copies of one full address; true when there was one. */
    public function forgetUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts) || empty($parts['host'])) {
            return false;
        }

        $uri = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
        $file = PageCacheServer::path(base_path(), PageCacheServer::key($parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''), $uri));
        $existed = is_file($file);
        $this->unlink($file);

        return $existed;
    }

    /** Whether a full address has a stored copy that stays fresh for at least $margin more seconds. */
    public function has(string $url, int $margin = 0): bool
    {
        $parts = parse_url($url);
        $uri = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
        $file = PageCacheServer::path(base_path(), PageCacheServer::key(($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : ''), $uri));

        return is_file($file) && (int) @filemtime($file) >= time() - PageCacheServer::TTL + $margin;
    }

    /**
     * Changes on every flush. A request notes it before rendering and only stores its page if
     * no flush happened meanwhile, so a page rendered before a change (e.g. a new members-only
     * rule) can't be written into the freshly emptied cache.
     */
    public function generation(): string
    {
        return (string) @file_get_contents($this->generationFile());
    }

    public function store(Request $request, Response $response, ?string $generation = null): void
    {
        $file = PageCacheServer::path(base_path(), PageCacheServer::key($request->getHttpHost(), $request->getRequestUri()));

        $dir = dirname($file);

        try {
            if ($generation !== null && $generation !== $this->generation()) {
                return;
            }

            if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
                return;
            }

            $html = (string) $response->getContent();

            foreach ($this->compressed($html) as $suffix => $bytes) {
                $this->write($file.$suffix, $bytes);
            }

            if (! $this->write($file, $html)) {
                return;
            }

            // A flush that landed while we were writing: drop the page we just wrote.
            if ($generation !== null && $generation !== $this->generation()) {
                $this->unlink($file);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * The compressed twins of a page, so the front door can send them without compressing on every hit.
     *
     * @return array<string, string>
     */
    private function compressed(string $html): array
    {
        $copies = [];

        if (\App\Core\System\ServerCapabilities::brotliAvailable() && ($br = @brotli_compress($html, 9)) !== false) {
            $copies[PageCacheServer::ENCODINGS['br']] = $br;
        }

        if (\App\Core\System\ServerCapabilities::gzipAvailable() && ($gz = @gzencode($html, 6)) !== false) {
            $copies[PageCacheServer::ENCODINGS['gzip']] = $gz;
        }

        return $copies;
    }

    private function write(string $path, string $bytes): bool
    {
        $tmp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';

        if (File::put($tmp, $bytes) === false || ! @rename($tmp, $path)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }

    private function unlink(string $file): void
    {
        foreach (PageCacheServer::copies($file) as $copy) {
            @unlink($copy);
        }
    }

    /**
     * Remembers the security headers of a page just cached, as the visitor finally got them (plugins such as
     * Qalam Security add them outside the page cache), so cache hits send the same CSP, HSTS and frame rules.
     */
    public function storeHeaders(Response $response): void
    {
        $headers = [];

        foreach (PageCacheServer::SECURITY_HEADERS as $name) {
            if ($response->headers->has($name)) {
                $headers[$name] = (string) $response->headers->get($name);
            }
        }

        $data = json_encode(['headers' => $headers, 'powered_by' => $response->headers->has('X-Powered-By')]);
        $path = PageCacheServer::headersPath(base_path());

        try {
            if (@file_get_contents($path) !== $data) {
                File::ensureDirectoryExists(dirname($path));
                File::put($path, $data, true);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function flush(): void
    {
        Hooks::doAction('cache.site.flushing');
        $this->clear();
        Hooks::doAction('cache.site.flushed');
    }

    private function clear(): void
    {
        // Bump the generation BEFORE clearing, so a request that is still rendering an old
        // version sees the change and skips (or removes) its write.
        $this->renew();
        @file_put_contents($this->epochFile(), bin2hex(random_bytes(8)), LOCK_EX);

        $directory = PageCacheServer::directory(base_path());

        // Move the folder aside first (atomic), so a concurrent flush or request never walks a
        // folder that is being deleted, then remove the old copy, ignoring files that vanish.
        $retired = $directory.'.old-'.bin2hex(random_bytes(4));

        if (! is_dir($directory)) {
            return;
        }

        if (! @rename($directory, $retired)) {
            report(new \RuntimeException("Could not move the page cache folder aside ({$directory}); deleting it in place."));
            $retired = $directory;
        }

        try {
            File::deleteDirectory($retired);
        } catch (\UnexpectedValueException|\ErrorException) {
        }
    }

    /** Starts a new generation: renders already under way skip their write, and cached documents retire. */
    public function renew(): void
    {
        @file_put_contents($this->generationFile(), bin2hex(random_bytes(8)), LOCK_EX);
    }

    /** Changes only when the whole cache is flushed, so every cached page keeps a matching shared CSP nonce. */
    public function epoch(): string
    {
        $value = (string) @file_get_contents($this->epochFile());

        if ($value === '') {
            $value = bin2hex(random_bytes(8));
            @file_put_contents($this->epochFile(), $value, LOCK_EX);
        }

        return $value;
    }

    private function epochFile(): string
    {
        return PageCacheServer::directory(base_path()).'.epoch';
    }

    private function generationFile(): string
    {
        return PageCacheServer::directory(base_path()).'.generation';
    }
}
