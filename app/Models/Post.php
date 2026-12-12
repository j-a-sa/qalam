<?php

declare(strict_types=1);

namespace App\Models;

use App\Content\ContentTypes;
use App\Content\Values;
use App\Core\Content\ContentRenderer;
use App\Core\Content\ReservedSlugs;
use App\Models\Concerns\HasSlug;
use App\Plugins\Hooks;
use App\Search\Analyzer;
use App\Search\SearchDocument;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;

class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory, Searchable, SoftDeletes;

    use HasSlug {
        uniqueSlug as protected numberedSlug;
    }

    public const TYPE_POST = 'post';

    public const TYPE_PAGE = 'page';

    public const DRAFT = 'draft';

    public const SCHEDULED = 'scheduled';

    public const PUBLISHED = 'published';

    public const PRIVATE = 'private';

    public const STATUSES = [self::DRAFT, self::SCHEDULED, self::PUBLISHED, self::PRIVATE];

    public const MAX_REVISIONS = 20;

    /**
     * Columns a listing needs: everything except the editor document, the search copy of the text and
     * the page's custom code, which can be large and are never shown in a list.
     */
    public const LISTING_COLUMNS = [
        'id', 'type', 'locale', 'direction', 'translation_group', 'title', 'slug', 'excerpt', 'content_html',
        'status', 'published_at', 'author_id', 'parent_id', 'template', 'menu_order', 'featured_media_id',
        'meta_title', 'meta_description', 'og_image_id', 'noindex', 'created_at', 'updated_at', 'deleted_at',
    ];

    protected string $slugFrom = 'title';

    protected $fillable = [
        'type', 'locale', 'direction', 'translation_group', 'title', 'slug', 'excerpt', 'content',
        'status', 'published_at', 'author_id', 'parent_id', 'template', 'menu_order',
        'featured_media_id', 'meta_title', 'meta_description', 'og_image_id', 'noindex', 'custom_code',
    ];

    protected $attributes = [
        'type' => self::TYPE_POST,
        'status' => self::DRAFT,
    ];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'published_at' => 'datetime',
            'noindex' => 'boolean',
            'menu_order' => 'integer',
            'custom_code' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Post $post) {
            $post->locale = array_key_exists((string) $post->locale, config('qalam.locales')) ? $post->locale : config('app.locale');
            $post->direction = in_array($post->direction, ['rtl', 'ltr'], true) && $post->isDirty('direction')
                ? $post->direction
                : qalam_dir($post->locale);

            if ($post->isDirty('content') || $post->content_html === null) {
                // null (not '') when rendering failed, so the next save tries again.
                $post->content_html = app(ContentRenderer::class)->tryRender($post->content);
            }

            $post->search_text = Values::searchText($post);
            $post->search_index = Analyzer::indexString($post->search_text);

            if ($post->status === self::PUBLISHED && ! $post->published_at) {
                $post->published_at = now();
            }

            if ($post->status === self::PUBLISHED && $post->published_at->isFuture() && $post->getOriginal('status') !== self::PUBLISHED) {
                $post->status = self::SCHEDULED;
            }

            if ($post->status === self::SCHEDULED && (! $post->published_at || $post->published_at->isPast())) {
                $post->status = self::PUBLISHED;
                $post->published_at ??= now();
            }
        });

        static::updating(function (Post $post) {
            if ($post->isDirty(['title', 'excerpt', 'content']) && (ContentTypes::type($post->type)?->allows('revisions') ?? true)) {
                $post->revisions()->create([
                    'user_id' => auth()->id(),
                    'title' => $post->getOriginal('title'),
                    'excerpt' => $post->getOriginal('excerpt'),
                    'content' => $post->getRawOriginal('content') !== null ? json_decode($post->getRawOriginal('content'), true) : null,
                ]);

                $stale = $post->revisions()->orderByDesc('id')->pluck('id')->slice(self::MAX_REVISIONS);

                if ($stale->isNotEmpty()) {
                    PostRevision::query()->whereIn('id', $stale)->delete();
                }
            }
        });
    }

    public function searchableAs(): string
    {
        return config('scout.prefix').'posts';
    }

    public function toSearchableArray(): array
    {
        return SearchDocument::for($this);
    }

    public function shouldBeSearchable(): bool
    {
        return SearchDocument::indexable($this);
    }

    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query->with('tags:tags.id,tags.name');
    }

    protected function slugScope(Builder $query): Builder
    {
        return $query->where('type', $this->type);
    }

    /** Pages live at /{slug}: a slug a fixed route already answers (search, feed, admin…) would never be reached. */
    protected function reservedSlug(string $slug): bool
    {
        if ($this->type !== self::TYPE_PAGE) {
            return false;
        }

        return $this->takesNewSlug() ? ReservedSlugs::isReserved($slug) : ReservedSlugs::isAnswered($slug);
    }

    public function uniqueSlug(string $base): string
    {
        return $this->numberedSlug($this->type === self::TYPE_PAGE && $this->takesNewSlug() ? ReservedSlugs::free($base) : $base);
    }

    private function takesNewSlug(): bool
    {
        return ! $this->exists || $this->isDirty('slug');
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::PUBLISHED)->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->status === self::PUBLISHED && $this->published_at !== null && ! $this->published_at->isFuture();
    }

    public function restoreRevision(PostRevision $revision): void
    {
        Hooks::doAction('content.revision.restoring', $this, $revision);

        $this->update([
            'title' => $revision->title,
            'excerpt' => $revision->excerpt,
            'content' => $revision->content,
        ]);

        Hooks::doAction('content.revision.restored', $this, $revision);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function featuredMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'featured_media_id');
    }

    public function ogImage(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'og_image_id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PostRevision::class);
    }
}
