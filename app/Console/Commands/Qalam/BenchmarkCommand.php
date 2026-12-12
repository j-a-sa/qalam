<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Core\Cache\ObjectCache;
use App\Core\Cache\PageCache;
use App\Core\Cache\PageCacheServer;
use App\Core\Cache\PageWarmer;
use App\Models\Category;
use App\Models\Post;
use App\Themes\ViewData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Measures the main public pages: response time, memory and database queries, rendered with no caches
 * ("cold"), with warm object caches ("warm") and served from the page cache ("cached"). Results are saved
 * per version in storage/app/qalam/benchmarks so a later version can be compared with --compare.
 */
class BenchmarkCommand extends QalamCommand
{
    protected $signature = 'qalam:benchmark
        {--runs=5 : Measurements per page and mode (the median is kept)}
        {--path=* : Measure these addresses instead of the default pages}
        {--compare= : A saved version to compare with (default: the newest other one)}
        {--no-save : Do not save the results}';

    protected $description = 'Measure response time, memory and queries of the main pages with and without caches';

    public const DIRECTORY = 'app/qalam/benchmarks';

    protected function perform(): int
    {
        $runs = max(1, min(50, (int) $this->option('runs')));
        $results = [];

        foreach ($this->pages() as $name => $url) {
            $results[$name] = [
                'url' => $url,
                'cold' => $this->measure($url, $runs, 'cold'),
                'warm' => $this->measure($url, $runs, 'warm'),
                'cached' => $this->measure($url, $runs, 'cached'),
            ];
        }

        $report = [
            'version' => (string) config('qalam.version'),
            'measured_at' => now()->toIso8601String(),
            'php' => PHP_VERSION,
            'object_cache' => ObjectCache::driver(),
            'opcache' => function_exists('opcache_get_status') && (bool) (@opcache_get_status(false)['opcache_enabled'] ?? false),
            'runs' => $runs,
            'pages' => $results,
        ];

        $previous = $this->previous((string) $this->option('compare'), $report['version']);
        $path = $this->option('no-save') ? null : $this->save($report);

        if (! $this->json()) {
            $this->table(
                ['page', 'cold ms', 'warm ms', 'cached ms', 'queries cold/warm', 'memory MB', $previous ? 'vs '.$previous['version'] : ''],
                collect($results)->map(fn (array $page, string $name) => [
                    $name,
                    $page['cold']['ms'] ?? '-',
                    $page['warm']['ms'] ?? '-',
                    $page['cached']['ms'] ?? '-',
                    ($page['cold']['queries'] ?? '-').' / '.($page['warm']['queries'] ?? '-'),
                    $page['cold']['memory_mb'] ?? '-',
                    $this->difference($page, $previous['pages'][$name] ?? null),
                ])->values()->all(),
            );

            $this->line($previous ? $this->t('benchmark.compare', ['version' => $previous['version']]) : $this->t('benchmark.no_previous'));
        }

        return $this->success($path ? $this->t('benchmark.saved', ['path' => $path]) : '', $report + ['compared_with' => $previous['version'] ?? null]);
    }

    /** @return array<string, string> */
    private function pages(): array
    {
        $paths = array_values(array_filter((array) $this->option('path'), 'is_string'));

        if ($paths !== []) {
            return collect($paths)->mapWithKeys(fn (string $path) => [$path => url('/'.ltrim($path, '/'))])->all();
        }

        $pages = ['home' => url('/')];

        if ($post = Post::query()->where('type', Post::TYPE_POST)->published()->latest('published_at')->first()) {
            $pages['post'] = ViewData::postUrl($post);
        }

        if ($page = Post::query()->where('type', Post::TYPE_PAGE)->published()->first()) {
            $pages['page'] = ViewData::postUrl($page);
        }

        if ($category = Category::query()->whereHas('posts')->first()) {
            $pages['category'] = ViewData::link('/category/'.rawurlencode($category->slug));
        }

        return $pages + ['search' => url('/search?q=a'), 'feed' => url('/feed'), 'sitemap' => url('/sitemap.xml')];
    }

    /** @return array{ms: float, memory_mb: float, queries: int, status: int}|null */
    private function measure(string $url, int $runs, string $mode): ?array
    {
        $samples = [];

        if ($mode === 'warm' || $mode === 'cached') {
            app(PageCache::class)->flush();
            PageWarmer::dispatch($url);
        }

        for ($i = 0; $i < $runs; $i++) {
            if ($mode === 'cold') {
                app(PageCache::class)->flush();
                app(ObjectCache::class)->flush();
            } elseif ($mode === 'warm') {
                app(PageCache::class)->forgetUrl($url);
            }

            $samples[] = $mode === 'cached' ? $this->fromPageCache($url) : $this->render($url);
        }

        $samples = array_values(array_filter($samples));

        if ($samples === []) {
            return null;
        }

        usort($samples, fn ($a, $b) => $a['ms'] <=> $b['ms']);

        return $samples[intdiv(count($samples), 2)];
    }

    private function render(string $url): ?array
    {
        gc_collect_cycles();
        $memory = memory_get_usage();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $start = hrtime(true);
        $response = PageWarmer::dispatch($url);
        $ms = (hrtime(true) - $start) / 1e6;
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $response === null ? null : [
            'ms' => round($ms, 2),
            'memory_mb' => round(max(0, memory_get_peak_usage() - $memory) / 1048576, 2),
            'queries' => $queries,
            'status' => $response->getStatusCode(),
        ];
    }

    /** Serves the address the way public/index.php does before Laravel starts. */
    private function fromPageCache(string $url): ?array
    {
        $parts = parse_url($url);
        $server = $_SERVER;
        $cookies = $_COOKIE;
        $get = $_GET;
        $_SERVER = array_merge($server, [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : ''),
            'HTTP_HOST' => ($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : ''),
            'HTTP_ACCEPT_ENCODING' => 'br, gzip',
        ]);
        $_COOKIE = [];
        parse_str((string) ($parts['query'] ?? ''), $_GET);
        $level = ob_get_level();

        try {
            ob_start();
            $start = hrtime(true);
            $served = PageCacheServer::serve(base_path());
            $ms = (hrtime(true) - $start) / 1e6;
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            $_SERVER = $server;
            $_COOKIE = $cookies;
            $_GET = $get;
        }

        return $served ? ['ms' => round($ms, 3), 'memory_mb' => 0.0, 'queries' => 0, 'status' => 200] : null;
    }

    private function save(array $report): string
    {
        $directory = storage_path(self::DIRECTORY);
        File::ensureDirectoryExists($directory);
        $file = $directory.'/'.preg_replace('~[^0-9A-Za-z._-]~', '-', $report['version']).'-'.now()->format('Ymd-His').'.json';
        File::put($file, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $file;
    }

    private function previous(string $version, string $current): ?array
    {
        foreach (collect(File::glob(storage_path(self::DIRECTORY).'/*.json'))->sortDesc() as $file) {
            $data = json_decode((string) File::get($file), true);

            if (! is_array($data) || ! isset($data['version'], $data['pages'])) {
                continue;
            }

            if ($version !== '' ? $data['version'] === $version : $data['version'] !== $current) {
                return $data;
            }
        }

        return null;
    }

    private function difference(array $page, ?array $before): string
    {
        $now = $page['warm']['ms'] ?? null;
        $then = $before['warm']['ms'] ?? null;

        if (! $now || ! $then) {
            return '';
        }

        $change = ($now - $then) / $then * 100;

        return ($change > 0 ? '+' : '').round($change).'%';
    }
}
