<?php

declare(strict_types=1);

namespace App\Core\Backup;

use App\Core\Content\ContentRenderer;
use App\Domain\UrlRewriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * After a package from another site is restored, replaces that site's address with this one in
 * post content (TipTap links and images, stored HTML, custom code), custom menu links and
 * settings values. Matching is UrlRewriter's, the same as the core "Change domain" tool.
 */
final class SiteMove
{
    public static function same(string $a, string $b): bool
    {
        return self::normalize($a) === self::normalize($b);
    }

    public static function normalize(string $url): string
    {
        return strtolower(rtrim(trim($url), '/'));
    }

    /** @return array{posts: int, links: int, settings: int} */
    public static function rewrite(string $from, string $to): array
    {
        $rewriter = new UrlRewriter($from, $to);
        $counts = ['posts' => 0, 'links' => 0, 'settings' => 0];

        if (! $rewriter->isValid()) {
            return $counts;
        }

        if (Schema::hasTable('posts')) {
            $counts['posts'] = self::posts($rewriter);
        }

        if (Schema::hasTable('menu_items')) {
            DB::table('menu_items')->where('type', 'custom')->whereNotNull('url')->orderBy('id')->chunkById(200, function ($rows) use ($rewriter, &$counts) {
                foreach ($rows as $row) {
                    $url = $rewriter->replaceUrl((string) $row->url);

                    if ($url !== $row->url) {
                        DB::table('menu_items')->where('id', $row->id)->update(['url' => $url]);
                        $counts['links']++;
                    }
                }
            });
        }

        if (Schema::hasTable('settings')) {
            DB::table('settings')->orderBy('id')->chunkById(200, function ($rows) use ($rewriter, &$counts) {
                foreach ($rows as $row) {
                    if (SiteIdentity::preserved((string) $row->group, (string) $row->key) || ! is_string($row->value)) {
                        continue;
                    }

                    $changed = false;
                    $value = $rewriter->rewriteValue(json_decode($row->value, true), $changed);

                    if ($changed) {
                        DB::table('settings')->where('id', $row->id)->update(['value' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                        $counts['settings']++;
                    }
                }
            });
        }

        return $counts;
    }

    private static function posts(UrlRewriter $rewriter): int
    {
        $renderer = app(ContentRenderer::class);
        $columns = ['id', 'content', 'content_html', 'custom_code'];
        $posts = 0;

        DB::table('posts')->select($columns)->orderBy('id')->chunkById(100, function ($rows) use ($rewriter, $renderer, &$posts) {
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

                $html = $renderer->tryRender(is_array($content) ? $content : $row->content);

                if ($html === null && is_string($row->content_html)) {
                    $html = $rewriter->replaceInText($row->content_html);
                }

                if ($html !== null && $html !== $row->content_html) {
                    $update['content_html'] = $html;
                }

                if (is_string($row->custom_code)) {
                    $codeChanged = false;
                    $code = $rewriter->rewriteValue(json_decode($row->custom_code, true), $codeChanged);

                    if ($codeChanged) {
                        $update['custom_code'] = json_encode($code, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                }

                if ($update !== []) {
                    DB::table('posts')->where('id', $row->id)->update($update);
                    $posts++;
                }
            }
        });

        return $posts;
    }
}
