<?php

declare(strict_types=1);

namespace App\Domain;

use App\Core\Cache\PageCache;
use App\Core\Content\ContentRenderer;
use App\Installer\EnvironmentWriter;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

/**
 * Moves a site to a new address (e.g. staging new.domain.com -> domain.com).
 *
 * Used by both `php artisan qalam:change-domain` and the "Change domain" action in the admin,
 * so the two always behave the same.
 *
 * Order: write APP_URL, clear caches, rewrite stored content, flush the page cache.
 */
class ChangeDomain
{
    private const LOCK = 'qalam.change-domain';

    /** @var list<array{status: string, message: string}> */
    private array $steps = [];

    private ?Closure $listener = null;

    public function __construct(
        private readonly PageCache $pageCache,
        private readonly ContentRenderer $renderer,
    ) {}

    /**
     * Validates a site address and returns it in the form stored in APP_URL
     * (scheme://host[:port][/path], no trailing slash).
     *
     * @throws InvalidArgumentException with a translated message
     */
    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);
        $parts = parse_url($url);

        if ($url === '' || $parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException(__('domain.errors.invalid_url'));
        }

        $scheme = strtolower($parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException(__('domain.errors.invalid_scheme'));
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException(__('domain.errors.invalid_url'));
        }

        $host = rtrim(mb_strtolower($parts['host']), '.');
        $ascii = $host;

        if (preg_match('/[^\x20-\x7e]/', $host)) {
            $ascii = function_exists('idn_to_ascii') ? idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : false;

            if ($ascii === false) {
                throw new InvalidArgumentException(__('domain.errors.invalid_host'));
            }
        }

        $isIp = filter_var(trim($ascii, '[]'), FILTER_VALIDATE_IP) !== false;

        if (! $isIp && (filter_var($ascii, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false || ! preg_match('/^[a-z0-9.-]+$/', $ascii))) {
            throw new InvalidArgumentException(__('domain.errors.invalid_host'));
        }

        $path = rtrim($parts['path'] ?? '', '/');

        if ($path !== '' && ! preg_match('#^(/[A-Za-z0-9._~%-]+)+$#', $path)) {
            throw new InvalidArgumentException(__('domain.errors.invalid_url'));
        }

        return $scheme.'://'.$ascii.(isset($parts['port']) ? ':'.$parts['port'] : '').$path;
    }

    /**
     * @param  Closure(string $status, string $message): void|null  $listener  called for every step as it happens
     */
    public function run(string $url, bool $dryRun = false, ?Closure $listener = null): ChangeDomainResult
    {
        $this->steps = [];
        $this->listener = $listener;
        $oldUrl = rtrim((string) config('app.url'), '/');

        try {
            $newUrl = self::normalizeUrl($url);
        } catch (InvalidArgumentException $e) {
            return $this->fail($oldUrl, null, $e->getMessage());
        }

        if ($newUrl === $oldUrl) {
            return $this->fail($oldUrl, $newUrl, __('domain.errors.same_url'));
        }

        $env = new EnvironmentWriter(config('qalam.env_path'));

        if (! is_file($env->path()) || ! is_writable($env->path())) {
            return $this->fail($oldUrl, $newUrl, __('domain.errors.env_not_writable', ['path' => $env->path()]));
        }

        $this->step('info', __('domain.steps.plan', ['old' => $oldUrl, 'new' => $newUrl]));

        if ($dryRun) {
            $this->step('planned', __('domain.steps.would_write', ['path' => config('qalam.env_path'), 'url' => $newUrl]));
            $this->step('planned', __('domain.steps.would_clear'));
            $this->step('planned', __('domain.steps.would_rewrite'));
            $this->step('info', __('domain.steps.dry_run'));

            return new ChangeDomainResult(true, $oldUrl, $newUrl, $this->steps, dryRun: true);
        }

        $lock = Cache::lock(self::LOCK, 300);

        if (! $lock->get()) {
            return $this->fail($oldUrl, $newUrl, __('domain.errors.busy'));
        }

        try {
            if (! app()->runningInConsole()) {
                @set_time_limit(0);
            }

            return $this->apply($env, $oldUrl, $newUrl);
        } finally {
            $lock->release();
        }
    }

    private function apply(EnvironmentWriter $env, string $oldUrl, string $newUrl): ChangeDomainResult
    {
        try {
            $env->set(['APP_URL' => $newUrl]);
        } catch (Throwable $e) {
            report($e);

            return $this->fail($oldUrl, $newUrl, __('domain.errors.env_write_failed', ['path' => $env->path()]));
        }

        $this->useUrl($newUrl);
        $this->step('done', __('domain.steps.env_written', ['url' => $newUrl]));

        $this->clearCaches();

        try {
            $this->rewriteContent($oldUrl, $newUrl);
        } catch (Throwable $e) {
            report($e);
            $this->step('warning', __('domain.steps.content_failed'));
        }

        $this->pageCache->flush();
        $this->step('done', __('domain.steps.page_cache'));

        $sessionDomain = $env->get('SESSION_DOMAIN');

        if (filled($sessionDomain) && $sessionDomain !== 'null' && ! str_ends_with(SiteHost::normalize($newUrl), ltrim($sessionDomain, '.'))) {
            $this->step('warning', __('domain.steps.session_domain', ['value' => $sessionDomain]));
        }

        $this->step('info', __('domain.steps.next', ['url' => $newUrl]));

        return new ChangeDomainResult(true, $oldUrl, $newUrl, $this->steps);
    }

    /** Runs config:clear, route:clear and view:clear; a failure is reported, not fatal. */
    protected function clearCaches(): void
    {
        foreach (['config:clear', 'route:clear', 'view:clear'] as $command) {
            try {
                Artisan::call($command);
            } catch (Throwable $e) {
                report($e);
                $this->step('warning', __('domain.steps.cache_failed', ['command' => $command]));
            }
        }

        $this->step('done', __('domain.steps.caches_cleared'));
    }

    /** Applies the address to the running process too (upload URLs read it). */
    private function useUrl(string $url): void
    {
        config([
            'app.url' => $url,
            'filesystems.disks.uploads.url' => $url.'/uploads',
        ]);

        Storage::forgetDisk('uploads');
    }

    /**
     * Content stores upload references as relative paths (media, settings, section images), but
     * two things can still carry the old address:
     *  - links/images typed or pasted with the full old URL (and older demo content), and
     *  - posts.content_html, the rendered HTML stored for speed, which contains absolute upload URLs.
     * Both are fixed here, without creating revisions or touching updated_at. Matching lives in UrlRewriter.
     */
    private function rewriteContent(string $oldUrl, string $newUrl): void
    {
        $rewriter = new UrlRewriter($oldUrl, $newUrl);
        $posts = 0;
        $links = 0;

        if ($rewriter->isValid() && Schema::hasTable('posts')) {
            DB::table('posts')->select(['id', 'content', 'content_html'])->orderBy('id')->chunkById(100, function ($rows) use ($rewriter, &$posts) {
                foreach ($rows as $row) {
                    $content = is_string($row->content) ? json_decode($row->content, true) : null;
                    $changed = false;
                    $update = [];

                    if (is_array($content)) {
                        $content = $rewriter->rewriteNode($content, $changed);

                        if ($changed) {
                            $update['content'] = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        }
                    }

                    $html = $this->renderer->tryRender(is_array($content) ? $content : $row->content);

                    if ($html === null && is_string($row->content_html)) {
                        $html = $rewriter->replaceInText($row->content_html);
                    }

                    if ($html !== null && $html !== $row->content_html) {
                        $update['content_html'] = $html;
                    }

                    if ($update !== []) {
                        DB::table('posts')->where('id', $row->id)->update($update);
                        $posts++;
                    }
                }
            });
        }

        if ($rewriter->isValid() && Schema::hasTable('menu_items')) {
            DB::table('menu_items')->where('type', 'custom')->whereNotNull('url')->orderBy('id')->chunkById(200, function ($rows) use ($rewriter, &$links) {
                foreach ($rows as $row) {
                    $url = $rewriter->replaceUrl((string) $row->url);

                    if ($url !== $row->url) {
                        DB::table('menu_items')->where('id', $row->id)->update(['url' => $url]);
                        $links++;
                    }
                }
            });
        }

        $this->step('done', __('domain.steps.content', ['posts' => $posts, 'links' => $links]));
    }

    private function step(string $status, string $message): void
    {
        $this->steps[] = ['status' => $status, 'message' => $message];

        if ($this->listener) {
            ($this->listener)($status, $message);
        }
    }

    private function fail(string $oldUrl, ?string $newUrl, string $error): ChangeDomainResult
    {
        $this->step('failed', $error);

        return new ChangeDomainResult(false, $oldUrl, $newUrl, $this->steps, error: $error);
    }
}
