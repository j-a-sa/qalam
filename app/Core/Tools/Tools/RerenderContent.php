<?php

declare(strict_types=1);

namespace App\Core\Tools\Tools;

use App\Core\Content\ContentRenderer;
use App\Core\Tools\Tool;
use App\Models\ToolRun;
use Illuminate\Support\Facades\DB;

/**
 * Regenerates posts.content_html (and the search text derived from it) from the stored TipTap JSON
 * for every post and page. Writes go straight to the table: no revisions, updated_at untouched.
 */
class RerenderContent extends Tool
{
    public const CHUNK = 50;

    public function __construct(private readonly ContentRenderer $renderer) {}

    public function key(): string
    {
        return 'rerender';
    }

    public function prepare(ToolRun $run): void
    {
        $run->total = DB::table('posts')->count();
        $run->state = ['last_id' => 0];
    }

    public function step(ToolRun $run): bool
    {
        $state = (array) $run->state;
        $lastId = (int) ($state['last_id'] ?? 0);

        $rows = DB::table('posts')
            ->select(['id', 'title', 'excerpt', 'content', 'content_html', 'search_text', 'updated_at'])
            ->where('id', '>', $lastId)
            ->orderBy('id')
            ->limit(self::CHUNK)
            ->get();

        foreach ($rows as $row) {
            $content = is_string($row->content) ? json_decode($row->content, true) : null;
            $html = $this->renderer->tryRender(is_array($content) ? $content : $row->content);

            // Rendering failed: keep the HTML we have rather than replacing it with nothing.
            if ($html === null) {
                $lastId = (int) $row->id;

                continue;
            }

            $search = $this->renderer->searchText($row->title, $row->excerpt, $html);

            if ($html !== $row->content_html || $search !== $row->search_text) {
                $run->affected += DB::table('posts')->where('id', $row->id)->where('updated_at', $row->updated_at)->update(['content_html' => $html, 'search_text' => $search]);
            }

            $lastId = (int) $row->id;
        }

        $run->progress += $rows->count();
        $run->state = ['last_id' => $lastId];

        return $rows->count() < self::CHUNK;
    }

    public function finish(ToolRun $run): void
    {
        $run->result = ['posts' => $run->progress, 'changed' => $run->affected];

        if ($run->affected > 0) {
            app(\App\Core\Cache\PageCache::class)->flush();
        }
    }
}
