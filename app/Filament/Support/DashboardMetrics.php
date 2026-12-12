<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Core\Cache\PageCache;
use App\Core\System\SchedulerHeartbeat;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Posts\PostResource;
use App\Models\Post;
use App\Plugins\Hooks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The numbers on the dashboard. Core supplies its own; plugins add theirs through the
 * "dashboard.metrics" filter, as arrays shaped like metric() accepts.
 */
class DashboardMetrics
{
    public const LIMIT = 4;

    /**
     * The welcome card, the numbers and the topbar bell all read these, on the page and in the lazy
     * widget request. They are built once and kept for a minute; any content change (which empties
     * the page cache) starts a fresh set.
     *
     * @return list<array{key: string, label: string, icon: string, value: int|string, series: list<int>, delta: ?int, url: ?string, note: ?string, tone: ?string, attention: ?array{count: int, text: string, tone: string}, sort: int}>
     */
    public static function all(): array
    {
        $key = 'qalam.dashboard.metrics.'.sha1(implode('|', [auth()->id(), app()->getLocale(), app(PageCache::class)->generation()]));

        return once(fn () => Cache::remember($key, 60, fn () => self::build()));
    }

    private static function build(): array
    {
        $metrics = self::core();

        try {
            $extra = Hooks::applyFilters('dashboard.metrics', []);
        } catch (Throwable $e) {
            report($e);
            $extra = [];
        }

        foreach (is_array($extra) ? $extra : [] as $metric) {
            if (is_array($metric) && is_string($metric['key'] ?? null) && is_string($metric['label'] ?? null)) {
                $metrics[] = self::metric($metric);
            }
        }

        usort($metrics, fn (array $a, array $b) => $a['sort'] <=> $b['sort']);

        return $metrics;
    }

    /** @return list<array> the cards shown, most important first */
    public static function cards(): array
    {
        return array_slice(self::all(), 0, self::LIMIT);
    }

    /** @return list<array{count: int, text: string, tone: string, url: ?string}> */
    public static function attention(): array
    {
        return array_values(array_filter(array_map(fn (array $m) => $m['attention'] ? $m['attention'] + ['url' => $m['url']] : null, self::all()), fn ($a) => is_array($a) && $a['count'] > 0));
    }

    public static function metric(array $m): array
    {
        $series = array_values(array_map('intval', array_slice((array) ($m['series'] ?? []), -6)));
        $attention = is_array($m['attention'] ?? null) && is_numeric($m['attention']['count'] ?? null) && is_string($m['attention']['text'] ?? null)
            ? ['count' => (int) $m['attention']['count'], 'text' => (string) $m['attention']['text'], 'tone' => in_array($m['attention']['tone'] ?? null, ['tint', 'warning'], true) ? $m['attention']['tone'] : 'tint']
            : null;

        return [
            'key' => (string) $m['key'],
            'label' => (string) $m['label'],
            'icon' => is_string($m['icon'] ?? null) ? $m['icon'] : 'heroicon-o-chart-bar',
            'value' => is_int($m['value'] ?? null) || is_string($m['value'] ?? null) ? $m['value'] : 0,
            'series' => $series,
            'delta' => is_numeric($m['delta'] ?? null) ? (int) $m['delta'] : null,
            'url' => is_string($m['url'] ?? null) ? $m['url'] : null,
            'note' => is_string($m['note'] ?? null) ? $m['note'] : null,
            'tone' => ($m['tone'] ?? null) === 'warning' ? 'warning' : null,
            'attention' => $attention,
            'sort' => (int) ($m['sort'] ?? 100),
        ];
    }

    /** @return list<int> counts per month for the last six months, oldest first */
    public static function monthly(callable $countBetween): array
    {
        $series = [];

        for ($i = 5; $i >= 0; $i--) {
            $start = now()->startOfMonth()->subMonthsNoOverflow($i);
            $series[] = (int) $countBetween($start, $start->copy()->endOfMonth());
        }

        return $series;
    }

    private static function core(): array
    {
        if (! PostResource::canViewAny()) {
            return [];
        }

        $posts = fn () => PostResource::getEloquentQuery()->whereNull('deleted_at');
        $counts = $posts()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $count = fn (string $status) => (int) ($counts[$status] ?? 0);
        $link = fn (string $status) => PostResource::getUrl('index', ['filters' => ['status' => ['value' => $status]]]);
        $published = self::monthly(fn (Carbon $from, Carbon $to) => $posts()->where('status', Post::PUBLISHED)->whereBetween('published_at', [$from, $to])->count());
        $nextScheduled = $posts()->where('status', Post::SCHEDULED)->whereNotNull('published_at')->min('published_at');
        $stale = $nextScheduled && ! SchedulerHeartbeat::healthy();

        $metrics = [
            self::metric([
                'key' => 'posts', 'label' => __('dashboard.stats.published'), 'icon' => 'heroicon-o-document-text', 'sort' => 10,
                'value' => $count(Post::PUBLISHED), 'series' => $published, 'delta' => $published[5] - $published[4], 'url' => $link(Post::PUBLISHED),
            ]),
            self::metric([
                'key' => 'drafts', 'label' => __('dashboard.stats.drafts'), 'icon' => 'heroicon-o-pencil-square', 'sort' => 50,
                'value' => $count(Post::DRAFT), 'url' => $link(Post::DRAFT),
            ]),
            self::metric([
                'key' => 'scheduled', 'label' => __('dashboard.stats.scheduled'), 'icon' => 'heroicon-o-clock', 'sort' => $stale ? 15 : 60,
                'value' => $count(Post::SCHEDULED), 'url' => $link(Post::SCHEDULED), 'tone' => $stale ? 'warning' : null,
                'note' => $stale ? __('dashboard.stats.scheduler_stale') : ($nextScheduled ? __('dashboard.stats.next', ['date' => Carbon::parse($nextScheduled)->locale(app()->getLocale())->diffForHumans()]) : null),
            ]),
        ];

        if (PageResource::canViewAny()) {
            $metrics[] = self::metric([
                'key' => 'pages', 'label' => __('dashboard.stats.pages'), 'icon' => 'heroicon-o-document', 'sort' => 70,
                'value' => PageResource::getEloquentQuery()->whereNull('deleted_at')->count(), 'url' => PageResource::getUrl('index'),
            ]);
        }

        return $metrics;
    }
}
