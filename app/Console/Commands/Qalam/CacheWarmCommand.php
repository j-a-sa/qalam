<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Http\Controllers\SeoController;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Throwable;

class CacheWarmCommand extends QalamCommand
{
    protected $signature = 'qalam:cache:warm {--limit=500 : The most addresses to visit}';

    protected $description = 'Visit every sitemap address so pages are cached before visitors arrive';

    protected function perform(): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $urls = array_slice(app(SeoController::class)->sitemapUrls(), 0, $limit);
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        $kernel = app(Kernel::class);
        $visited = 0;
        $failed = [];

        $bar = $this->json() ? null : $this->output->createProgressBar(count($urls));

        foreach ($urls as $url) {
            $bar?->advance();

            if (parse_url($url, PHP_URL_HOST) !== $host) {
                continue;
            }

            try {
                $request = Request::create($url, 'GET', server: ['HTTP_USER_AGENT' => 'Qalam cache warmer']);
                $response = $kernel->handle($request);
                $kernel->terminate($request, $response);
                $response->getStatusCode() < 400 ? $visited++ : $failed[$url] = $response->getStatusCode();
            } catch (Throwable $e) {
                $failed[$url] = $e->getMessage();
            }
        }

        $bar?->finish();

        if (! $this->json()) {
            $this->newLine();
        }

        $data = ['total' => count($urls), 'visited' => $visited, 'failed' => $failed];

        if ($failed !== []) {
            return $this->failure($this->t('cache.warm_partial', ['visited' => $visited, 'failed' => count($failed)]), $data);
        }

        return $this->success($this->t('cache.warmed', ['count' => $visited]), $data);
    }
}
