<?php

declare(strict_types=1);

namespace App\Core\Tools\Tools;

use App\Core\Cache\PageCache;
use App\Core\Content\ContentRenderer;
use App\Core\Settings\Settings;
use App\Core\Tools\Tool;
use App\Domain\ChangeDomain;
use App\Domain\UrlRewriter;
use App\Models\ToolRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Replaces an old base URL with a new one across stored data. A dry run counts what would change per
 * area without writing anything; the apply run writes the same changes. Writes go straight to the tables
 * (no revisions, updated_at untouched). Matching is shared with ChangeDomain (UrlRewriter).
 */
class ReplaceUrl extends Tool
{
    public const CHUNK = 100;

    /** Processing order; each area is a table walked by id. */
    public const AREAS = ['posts', 'settings', 'menus', 'redirects', 'media'];

    /** The counters shown to the admin. */
    public const COUNTERS = ['content', 'content_html', 'settings', 'menus', 'redirects', 'media'];

    private const TABLES = [
        'posts' => 'posts',
        'settings' => 'settings',
        'menus' => 'menu_items',
        'redirects' => 'qalam_seo_redirects',
        'media' => 'media',
    ];

    private const GUARDS = [
        'posts' => 'updated_at',
        'settings' => 'updated_at',
        'menus' => 'url',
        'redirects' => 'to_url',
        'media' => 'updated_at',
    ];

    private ?UrlRewriter $rewriter = null;

    public function __construct(private readonly ContentRenderer $renderer) {}

    public function key(): string
    {
        return 'replace_url';
    }

    public function validate(array $params): array
    {
        $old = ChangeDomain::normalizeUrl((string) ($params['old'] ?? ''));
        $new = ChangeDomain::normalizeUrl((string) ($params['new'] ?? ''));

        if ($old === $new) {
            throw new InvalidArgumentException(__('tools.errors.same_url'));
        }

        return ['old' => $old, 'new' => $new, 'dry_run' => (bool) ($params['dry_run'] ?? true)];
    }

    public function prepare(ToolRun $run): void
    {
        $total = 0;

        foreach (self::AREAS as $area) {
            if ($this->hasArea($area)) {
                $total += $this->query($area)->count();
            }
        }

        $run->total = $total;
        $run->state = ['area' => 0, 'last_id' => 0, 'counts' => array_fill_keys(self::COUNTERS, 0)];
    }

    public function step(ToolRun $run): bool
    {
        $state = (array) $run->state;
        $index = (int) ($state['area'] ?? 0);
        $this->rewriter = new UrlRewriter((string) ($run->params['old'] ?? ''), (string) ($run->params['new'] ?? ''));

        while ($index < count(self::AREAS) && ! $this->hasArea(self::AREAS[$index])) {
            $index++;
            $state['last_id'] = 0;
        }

        if ($index >= count(self::AREAS)) {
            $run->state = ['area' => $index] + $state;

            return true;
        }

        $area = self::AREAS[$index];
        $lastId = (int) ($state['last_id'] ?? 0);
        $rows = $this->query($area)->where('id', '>', $lastId)->orderBy('id')->limit(self::CHUNK)->get();
        $dry = (bool) ($run->params['dry_run'] ?? true);
        $counts = (array) ($state['counts'] ?? []);

        foreach ($rows as $row) {
            $update = $this->{'rewrite'.ucfirst($area)}($row, $counts);

            if ($update !== []) {
                $run->affected++;

                if (! $dry) {
                    $guard = self::GUARDS[$area];
                    DB::table(self::TABLES[$area])->where('id', $row->id)->where($guard, $row->{$guard})->update($update);
                }
            }

            $lastId = (int) $row->id;
        }

        $run->progress += $rows->count();

        if ($rows->count() < self::CHUNK) {
            $index++;
            $lastId = 0;
        }

        $run->state = ['area' => $index, 'last_id' => $lastId, 'counts' => $counts];

        return $index >= count(self::AREAS);
    }

    public function finish(ToolRun $run): void
    {
        $dry = (bool) ($run->params['dry_run'] ?? true);
        $counts = (array) ($run->state['counts'] ?? []);

        $run->result = ['dry_run' => $dry, 'counts' => $counts, 'old' => $run->params['old'] ?? null, 'new' => $run->params['new'] ?? null];

        if (! $dry && $run->affected > 0) {
            app(Settings::class)->flush();
            app(PageCache::class)->flush();
        }
    }

    private function rewriter(): UrlRewriter
    {
        return $this->rewriter ?? throw new InvalidArgumentException(__('tools.errors.invalid_url'));
    }

    private function hasArea(string $area): bool
    {
        return Schema::hasTable(self::TABLES[$area]);
    }

    private function query(string $area): \Illuminate\Database\Query\Builder
    {
        $query = DB::table(self::TABLES[$area]);

        return match ($area) {
            'posts' => $query->select(['id', 'content', 'content_html', 'search_text', 'updated_at']),
            'settings' => $query->select(['id', 'value', 'updated_at']),
            'menus' => $query->select(['id', 'url'])->whereNotNull('url'),
            'redirects' => $query->select(['id', 'to_url'])->whereNotNull('to_url'),
            'media' => $query->select(['id', 'path', 'variants', 'updated_at']),
        };
    }

    private function rewritePosts(object $row, array &$counts): array
    {
        $rewriter = $this->rewriter();
        $update = [];
        $content = is_string($row->content) ? json_decode($row->content, true) : null;
        $changed = false;

        if (is_array($content)) {
            $content = $rewriter->rewriteNode($content, $changed);
        }

        if ($changed) {
            $update['content'] = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $counts['content'] = ($counts['content'] ?? 0) + 1;
        }

        $html = $rewriter->replaceInText(($changed ? $this->renderer->tryRender($content) : null) ?? (string) $row->content_html);

        if ($html !== (string) $row->content_html) {
            $update['content_html'] = $html;
            $update['search_text'] = $rewriter->replaceInText((string) $row->search_text);
            $counts['content_html'] = ($counts['content_html'] ?? 0) + 1;
        }

        return $update;
    }

    private function rewriteSettings(object $row, array &$counts): array
    {
        $value = is_string($row->value) ? json_decode($row->value, true) : null;
        $changed = false;

        if ($value === null) {
            return [];
        }

        $value = $this->rewriter()->rewriteValue($value, $changed);

        if (! $changed) {
            return [];
        }

        $counts['settings'] = ($counts['settings'] ?? 0) + 1;

        return ['value' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }

    private function rewriteMenus(object $row, array &$counts): array
    {
        $url = $this->rewriter()->replaceUrl((string) $row->url);

        if ($url === $row->url) {
            return [];
        }

        $counts['menus'] = ($counts['menus'] ?? 0) + 1;

        return ['url' => $url];
    }

    private function rewriteRedirects(object $row, array &$counts): array
    {
        $url = $this->rewriter()->replaceUrl((string) $row->to_url);

        if ($url === $row->to_url) {
            return [];
        }

        $counts['redirects'] = ($counts['redirects'] ?? 0) + 1;

        return ['to_url' => $url];
    }

    private function rewriteMedia(object $row, array &$counts): array
    {
        $rewriter = $this->rewriter();
        $update = [];
        $path = $rewriter->replaceInText((string) $row->path);

        if ($path !== $row->path) {
            $update['path'] = $path;
        }

        $variants = is_string($row->variants) ? json_decode($row->variants, true) : null;
        $changed = false;

        if (is_array($variants)) {
            $variants = $rewriter->rewriteValue($variants, $changed);

            if ($changed) {
                $update['variants'] = json_encode($variants, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }

        if ($update !== []) {
            $counts['media'] = ($counts['media'] ?? 0) + 1;
        }

        return $update;
    }
}
