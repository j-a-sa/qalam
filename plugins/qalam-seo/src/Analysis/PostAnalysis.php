<?php

namespace QalamSeo\Analysis;

use App\Core\Arabic\ArabicText;
use App\Core\Content\ContentRenderer;
use App\Models\Post;
use QalamSeo\Models\PostSeo;

/** Runs the Analyzer on a saved post or on the editor's unsaved state, and stores the keyphrase and scores. */
final class PostAnalysis
{
    /**
     * @param  array{title?: ?string, meta_title?: ?string, meta_description?: ?string, excerpt?: ?string, slug?: ?string, content?: mixed, locale?: ?string, keyphrase?: ?string}  $input
     */
    public static function run(array $input, ?int $postId = null): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        $content = $input['content'] ?? null;
        $html = is_array($content) ? (string) app(ContentRenderer::class)->tryRender($content) : (string) $content;
        $keyphrase = trim((string) ($input['keyphrase'] ?? ''));

        return (new Analyzer)->analyze(
            trim((string) ($input['meta_title'] ?? '')) ?: $title,
            trim((string) ($input['meta_description'] ?? '')) ?: trim((string) ($input['excerpt'] ?? '')),
            trim((string) ($input['slug'] ?? '')) ?: ArabicText::slug($title),
            $html,
            $keyphrase,
            (string) ($input['locale'] ?? '') ?: app()->getLocale(),
            $keyphrase !== '' && self::taken($keyphrase, $postId),
        );
    }

    public static function forPost(Post $post, ?string $keyphrase = null): array
    {
        return self::run([
            'title' => $post->title,
            'meta_title' => $post->meta_title,
            'meta_description' => $post->meta_description,
            'excerpt' => $post->excerpt,
            'slug' => $post->slug,
            'content' => (string) $post->content_html,
            'locale' => $post->locale,
            'keyphrase' => $keyphrase ?? self::keyphrase($post),
        ], $post->getKey());
    }

    public static function keyphrase(?Post $post): ?string
    {
        return $post?->exists ? PostSeo::query()->where('post_id', $post->getKey())->value('focus_keyphrase') : null;
    }

    /** Whether another post or page that is not in the trash has the same focus keyphrase. */
    public static function taken(string $keyphrase, ?int $exceptPostId = null): bool
    {
        $key = Analyzer::key($keyphrase);

        return $key !== '' && PostSeo::query()
            ->where('keyphrase_key', $key)
            ->when($exceptPostId, fn ($query) => $query->where('post_id', '!=', $exceptPostId))
            ->whereIn('post_id', Post::query()->select('id'))
            ->exists();
    }

    public static function store(Post $post, ?string $keyphrase): void
    {
        $keyphrase = mb_substr(trim((string) $keyphrase), 0, 191);
        $result = self::forPost($post, $keyphrase);

        PostSeo::query()->updateOrCreate(['post_id' => $post->getKey()], [
            'focus_keyphrase' => $keyphrase === '' ? null : $keyphrase,
            'keyphrase_key' => $keyphrase === '' ? null : (Analyzer::key($keyphrase) ?: null),
            'seo_score' => $result['seo']['score'],
            'readability_score' => $result['readability']['score'],
        ]);
    }

    public static function refresh(Post $post): void
    {
        self::store($post, self::keyphrase($post));
    }
}
