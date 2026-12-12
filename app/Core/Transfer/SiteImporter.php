<?php

declare(strict_types=1);

namespace App\Core\Transfer;

use App\Content\ContentTypes;
use App\Content\Values;
use App\Core\Cache\PageCache;
use App\Core\Content\BulkContent;
use App\Core\Settings\Settings;
use App\Domain\UrlRewriter;
use App\Models\Category;
use App\Models\Media;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Throwable;
use ZipArchive;

/**
 * Reads an export (ExportFormat) into this site, a chunk at a time. Records that already exist here
 * (same email, same slug in the same language, same menu name...) are kept as they are and linked to;
 * the rest are created with new ids, and every reference between records is mapped to the new ids.
 * Links to the exported site's address are rewritten to this site's address.
 */
final class SiteImporter
{
    public const CHUNK = 100;

    public const MAX_ENTRIES = 200000;

    private const BLOCKED = '/\.(php\d?|phtml|phar|pht|phps|cgi|pl|py|sh|asp|aspx|jsp|htaccess|htpasswd|user\.ini|html?|xhtml|shtml)(\.|$)/i';

    private array $maps = [];

    private ?UrlRewriter $rewriter = null;

    public static function directory(): string
    {
        return storage_path('app/qalam/imports');
    }

    /**
     * Checks and unpacks the archive. Options: users (create missing users, default true),
     * settings (import settings, default true), user_id (author for content whose author is not imported).
     *
     * @throws RuntimeException with a translated message
     */
    public static function open(string $zipPath, array $options = []): array
    {
        $zip = new ZipArchive;

        if (! is_file($zipPath) || $zip->open($zipPath) !== true) {
            throw new RuntimeException(__('transfer.errors.not_zip'));
        }

        $dir = self::directory().'/work-'.Str::lower(Str::random(12));

        try {
            $manifest = json_decode((string) $zip->getFromName(ExportFormat::MANIFEST), true);

            if (! is_array($manifest) || ($manifest['format'] ?? null) !== ExportFormat::NAME) {
                throw new RuntimeException(__('transfer.errors.not_export'));
            }

            if ((int) ($manifest['version'] ?? 0) < 1 || (int) $manifest['version'] > ExportFormat::VERSION) {
                throw new RuntimeException(__('transfer.errors.version', ['version' => (string) ($manifest['version'] ?? '?')]));
            }

            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException(__('transfer.errors.too_many'));
            }

            File::ensureDirectoryExists($dir.'/media', 0755, true);
            $allowed = array_map(fn ($c) => ExportFormat::file($c), ExportFormat::COLLECTIONS);

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);

                if (str_ends_with($name, '/') || $name === ExportFormat::MANIFEST) {
                    continue;
                }

                if (! self::safeName($name)) {
                    throw new RuntimeException(__('transfer.errors.unsafe', ['name' => mb_substr($name, 0, 120)]));
                }

                if (! in_array($name, $allowed, true) && (! str_starts_with($name, ExportFormat::MEDIA_DIR) || preg_match(self::BLOCKED, $name))) {
                    continue;
                }

                $in = $zip->getStream($name);

                if ($in === false) {
                    continue;
                }

                $target = $dir.'/'.$name;
                File::ensureDirectoryExists(dirname($target), 0755, true);
                $out = fopen($target, 'wb');
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
            }
        } catch (Throwable $e) {
            File::deleteDirectory($dir);

            throw $e instanceof RuntimeException ? $e : new RuntimeException(__('transfer.errors.not_zip'));
        } finally {
            $zip->close();
        }

        File::put($dir.'/maps.json', '{}');

        return [
            'dir' => $dir,
            'manifest' => ['qalam' => $manifest['qalam'] ?? null, 'exported_at' => $manifest['exported_at'] ?? null, 'site' => (array) ($manifest['site'] ?? [])],
            'options' => [
                'users' => (bool) ($options['users'] ?? true),
                'settings' => (bool) ($options['settings'] ?? true),
                'user_id' => isset($options['user_id']) ? (int) $options['user_id'] : null,
            ],
            'index' => 0,
            'offset' => 0,
            'prefix' => 'imported/'.now()->format('Ymd-His').'/',
            'counts' => array_fill_keys(ExportFormat::COLLECTIONS, ['created' => 0, 'existing' => 0]),
        ];
    }

    /** How many records the archive holds, for progress. */
    public static function total(array $state): int
    {
        $total = 0;

        foreach (ExportFormat::COLLECTIONS as $collection) {
            $file = $state['dir'].'/'.ExportFormat::file($collection);

            if (is_file($file)) {
                $handle = fopen($file, 'rb');

                while (fgets($handle) !== false) {
                    $total++;
                }

                fclose($handle);
            }
        }

        return $total;
    }

    /** Imports the next chunk. Returns how many records it read and whether every collection is done. */
    public function next(array &$state): array
    {
        $index = (int) $state['index'];

        if ($index >= count(ExportFormat::COLLECTIONS)) {
            return [0, true];
        }

        $collection = ExportFormat::COLLECTIONS[$index];
        $file = $state['dir'].'/'.ExportFormat::file($collection);
        $records = [];
        $ended = true;

        if (is_file($file)) {
            $handle = fopen($file, 'rb');
            fseek($handle, (int) $state['offset']);
            $read = 0;

            while ($read < self::CHUNK && ($line = fgets($handle)) !== false) {
                $read++;
                $record = json_decode(trim($line), true);

                if (is_array($record)) {
                    $records[] = $record;
                }
            }

            $position = (int) ftell($handle);
            $ended = fgets($handle) === false;
            $state['offset'] = $position;
            fclose($handle);
        }

        $this->load($state);

        BulkContent::run(function () use ($collection, $records, &$state) {
            foreach ($records as $record) {
                $created = $this->{'import'.Str::studly($collection)}($record, $state);

                if ($created !== null) {
                    $state['counts'][$collection][$created ? 'created' : 'existing']++;
                }
            }
        });

        $this->save($state);

        if ($ended) {
            $state['index'] = $index + 1;
            $state['offset'] = 0;
        }

        return [count($records), $state['index'] >= count(ExportFormat::COLLECTIONS)];
    }

    /** Links what could only be linked once everything exists, empties the caches and removes the unpacked files. */
    public function finish(array &$state): array
    {
        $this->load($state);

        foreach ((array) ($this->maps['category_parents'] ?? []) as $id => $parent) {
            if ($new = $this->mapped('categories', $parent)) {
                Category::query()->whereKey((int) $id)->update(['parent_id' => $new]);
            }
        }

        ContentTypes::forget();
        Values::forget();

        foreach ((array) ($this->maps['post_links'] ?? []) as $id => $link) {
            $post = Post::query()->find((int) $id);

            if (! $post) {
                continue;
            }

            if (! empty($link['parent']) && ($parent = $this->mapped('posts', $link['parent']))) {
                Post::query()->whereKey($post->id)->update(['parent_id' => $parent]);
            }

            if (! empty($link['fields'])) {
                $values = $this->remapFields(ContentTypes::fieldsFor($post->type), Values::raw($post), true);
                DB::table('qalam_field_values')->where('post_id', $post->id)->update(['values' => json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
        }

        self::discard($state);
        app(Settings::class)->flush();
        app(PageCache::class)->flush();
        ContentTypes::forget();
        Values::forget();

        return (array) $state['counts'];
    }

    public static function discard(array $state): void
    {
        $dir = (string) ($state['dir'] ?? '');

        if ($dir !== '' && str_starts_with($dir, self::directory().'/work-')) {
            File::deleteDirectory($dir);
        }
    }

    private static function safeName(string $name): bool
    {
        return $name !== '' && ! str_contains($name, '\\') && ! str_starts_with($name, '/') && ! preg_match('#(^|/)\.\.?(/|$)#', $name) && ! preg_match('/[\x00-\x1f]/', $name);
    }

    private function load(array $state): void
    {
        $this->maps = (array) json_decode((string) @file_get_contents($state['dir'].'/maps.json'), true);
        $old = rtrim((string) ($state['manifest']['site']['url'] ?? ''), '/');
        $new = rtrim((string) config('app.url'), '/');
        $this->rewriter = null;

        if ($old !== '' && $old !== $new) {
            $rewriter = new UrlRewriter($old, $new);
            $this->rewriter = $rewriter->isValid() ? $rewriter : null;
        }
    }

    private function save(array $state): void
    {
        File::put($state['dir'].'/maps.json', json_encode($this->maps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function map(string $collection, mixed $old, int $new): void
    {
        $this->maps[$collection][(string) $old] = $new;
    }

    private function mapped(string $collection, mixed $old): ?int
    {
        if (! is_scalar($old) || $old === '') {
            return null;
        }

        $id = $this->maps[$collection][(string) $old] ?? null;

        return $id === null ? null : (int) $id;
    }

    private function importUsers(array $r, array $state): ?bool
    {
        $email = mb_strtolower(trim((string) ($r['email'] ?? '')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        if ($user = User::query()->whereRaw('lower(email) = ?', [$email])->first()) {
            $this->map('users', $r['id'] ?? '', $user->id);

            return false;
        }

        if (! $state['options']['users']) {
            return null;
        }

        $slug = is_string($r['slug'] ?? null) && ! User::query()->where('slug', $r['slug'])->exists() ? $r['slug'] : null;
        $user = User::query()->create([
            'name' => mb_substr(trim((string) ($r['name'] ?? '')) ?: Str::before($email, '@'), 0, 255),
            'email' => $email,
            'password' => Str::random(64),
            'locale' => $r['locale'] ?? null,
            'slug' => $slug,
            'bio' => $r['bio'] ?? null,
        ]);

        $roles = Role::query()->whereIn('name', array_values(array_filter((array) ($r['roles'] ?? []), 'is_string')))->where('guard_name', 'web')->pluck('name')->all();

        if ($roles !== []) {
            $user->syncRoles($roles);
        }

        $this->map('users', $r['id'] ?? '', $user->id);

        return true;
    }

    private function importCategories(array $r): ?bool
    {
        return $this->term(Category::class, 'categories', $r, ['description' => $r['description'] ?? null]);
    }

    private function importTags(array $r): ?bool
    {
        return $this->term(Tag::class, 'tags', $r, []);
    }

    private function term(string $model, string $collection, array $r, array $extra): ?bool
    {
        $name = trim((string) ($r['name'] ?? ''));

        if ($name === '') {
            return null;
        }

        $locale = $r['locale'] ?? null;
        $slug = trim((string) ($r['slug'] ?? ''));
        $existing = $slug !== '' ? $model::query()->where('slug', $slug)->where('locale', $locale)->first() : null;

        if ($existing) {
            $this->map($collection, $r['id'] ?? '', $existing->id);

            return false;
        }

        $attributes = ['name' => mb_substr($name, 0, 190), 'slug' => $slug !== '' ? Str::limit($slug, 190, '') : null, 'locale' => $locale] + $extra;
        $created = $model::query()->create(array_filter($attributes, fn ($v) => $v !== null));
        $this->map($collection, $r['id'] ?? '', $created->id);

        if ($collection === 'categories' && ! empty($r['parent_id'])) {
            $this->maps['category_parents'][(string) $created->id] = $r['parent_id'];
        }

        return true;
    }

    private function importContentTypes(array $r): ?bool
    {
        return $this->bySlug('qalam_content_types', 'content_types', $r, ['supports']);
    }

    private function importTaxonomies(array $r): ?bool
    {
        return $this->bySlug('qalam_taxonomies', 'taxonomies', $r, ['types']);
    }

    private function bySlug(string $table, string $collection, array $r, array $json): ?bool
    {
        if (! Schema::hasTable($table) || ! is_string($r['slug'] ?? null) || $r['slug'] === '') {
            return null;
        }

        if ($id = DB::table($table)->where('slug', $r['slug'])->value('id')) {
            $this->map($collection, $r['id'] ?? '', (int) $id);

            return false;
        }

        $this->map($collection, $r['id'] ?? '', (int) DB::table($table)->insertGetId($this->columns($table, $r, $json)));

        return true;
    }

    private function importFieldGroups(array $r): ?bool
    {
        if (! Schema::hasTable('qalam_field_groups') || ! is_string($r['title'] ?? null)) {
            return null;
        }

        if ($id = DB::table('qalam_field_groups')->where('title', $r['title'])->value('id')) {
            $this->map('field_groups', $r['id'] ?? '', (int) $id);

            return false;
        }

        $this->map('field_groups', $r['id'] ?? '', (int) DB::table('qalam_field_groups')->insertGetId($this->columns('qalam_field_groups', $r, ['locations', 'fields'])));

        return true;
    }

    private function importTerms(array $r): ?bool
    {
        $taxonomy = $this->mapped('taxonomies', $r['taxonomy_id'] ?? null);

        if (! $taxonomy || ! Schema::hasTable('qalam_terms') || ! is_string($r['slug'] ?? null)) {
            return null;
        }

        if ($id = DB::table('qalam_terms')->where('taxonomy_id', $taxonomy)->where('slug', $r['slug'])->value('id')) {
            $this->map('terms', $r['id'] ?? '', (int) $id);

            return false;
        }

        $this->map('terms', $r['id'] ?? '', (int) DB::table('qalam_terms')->insertGetId(['taxonomy_id' => $taxonomy] + $this->columns('qalam_terms', $r, [])));

        return true;
    }

    private function columns(string $table, array $r, array $json): array
    {
        $columns = Schema::getColumnListing($table);
        $out = [];

        foreach ($columns as $column) {
            if (in_array($column, ['id', 'taxonomy_id', 'created_at', 'updated_at'], true) || ! array_key_exists($column, $r)) {
                continue;
            }

            $value = $r[$column];
            $out[$column] = is_array($value) || (in_array($column, $json, true) && $value !== null)
                ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : $value;
        }

        foreach (['created_at', 'updated_at'] as $stamp) {
            if (in_array($stamp, $columns, true)) {
                $out[$stamp] = $this->date($r[$stamp] ?? null) ?? now();
            }
        }

        return $out;
    }

    private function importMedia(array $r, array $state): ?bool
    {
        $path = ltrim((string) ($r['path'] ?? ''), '/');

        if ($path === '' || ! self::safeName($path) || preg_match(self::BLOCKED, $path)) {
            return null;
        }

        $disk = Storage::disk('uploads');
        $existing = Media::query()->where('path', $path)->first();

        if ($existing && (int) $existing->size === (int) ($r['size'] ?? -1)) {
            $this->map('media', $r['id'] ?? '', $existing->id);

            return false;
        }

        $prefix = $existing || $disk->exists($path) ? (string) $state['prefix'] : '';
        $move = fn (mixed $p) => is_string($p) && $p !== '' ? $prefix.ltrim($p, '/') : $p;
        $paths = [$path, ...array_column(array_filter((array) ($r['variants'] ?? []), 'is_array'), 'path')];

        foreach ((array) ($r['formats'] ?? []) as $copies) {
            array_push($paths, ...array_values((array) $copies));
        }

        foreach (array_unique(array_filter($paths, 'is_string')) as $file) {
            $file = ltrim($file, '/');
            $source = $state['dir'].'/'.ExportFormat::MEDIA_DIR.$file;

            if (! self::safeName($file) || preg_match(self::BLOCKED, $file) || ! is_file($source)) {
                continue;
            }

            $stream = fopen($source, 'rb');
            $disk->writeStream($move($file), $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }

            if ($prefix !== '') {
                $this->maps['paths'][$file] = $move($file);
            }
        }

        $variants = array_map(fn ($v) => is_array($v) ? ['path' => $move($v['path'] ?? null)] + $v : $v, (array) ($r['variants'] ?? []));
        $formats = array_map(fn ($copies) => array_map($move, (array) $copies), (array) ($r['formats'] ?? []));

        $media = Media::withoutEvents(fn () => Media::query()->create([
            'disk' => 'uploads',
            'path' => $move($path),
            'filename' => mb_substr((string) ($r['filename'] ?? basename($path)), 0, 255),
            'original_name' => mb_substr((string) ($r['original_name'] ?? basename($path)), 0, 255),
            'mime' => (string) ($r['mime'] ?? 'application/octet-stream'),
            'size' => (int) ($r['size'] ?? 0),
            'width' => $r['width'] ?? null,
            'height' => $r['height'] ?? null,
            'alt' => is_array($r['alt'] ?? null) ? $r['alt'] : null,
            'caption' => is_array($r['caption'] ?? null) ? $r['caption'] : null,
            'variants' => $variants ?: null,
            'formats' => $formats ?: null,
            'folder' => Media::folderName($r['folder'] ?? null),
            'uploaded_by' => $this->mapped('users', $r['uploaded_by'] ?? null),
        ]));

        $this->map('media', $r['id'] ?? '', $media->id);

        return true;
    }

    private function importPosts(array $r, array $state): ?bool
    {
        $type = (string) ($r['type'] ?? '');
        $title = trim((string) ($r['title'] ?? ''));

        if ($type === '' || $title === '') {
            return null;
        }

        $locale = (string) ($r['locale'] ?? config('app.locale'));
        $slug = is_string($r['slug'] ?? null) && $r['slug'] !== '' ? $r['slug'] : null;

        if ($slug !== null && ($existing = Post::withTrashed()->where('type', $type)->where('locale', $locale)->where('slug', $slug)->first())) {
            if ($existing->trashed()) {
                $existing->restore();
            }

            $this->map('posts', $r['id'] ?? '', $existing->id);

            return false;
        }

        $content = $r['content'] ?? null;

        if (is_array($content)) {
            $content = $this->rewriteContent($content);
        }

        $post = new Post;
        $post->forceFill([
            'type' => mb_substr($type, 0, 30),
            'locale' => $locale,
            'direction' => $r['direction'] ?? null,
            'translation_group' => $r['translation_group'] ?? null,
            'title' => mb_substr($title, 0, 255),
            'slug' => $slug,
            'excerpt' => $r['excerpt'] ?? null,
            'content' => $content,
            'status' => in_array($r['status'] ?? null, [Post::PUBLISHED, Post::DRAFT, Post::SCHEDULED], true) ? $r['status'] : Post::DRAFT,
            'published_at' => $this->date($r['published_at'] ?? null),
            'author_id' => $this->mapped('users', $r['author_id'] ?? null) ?? $state['options']['user_id'],
            'template' => $r['template'] ?? null,
            'menu_order' => (int) ($r['menu_order'] ?? 0),
            'featured_media_id' => $this->mapped('media', $r['featured_media_id'] ?? null),
            'meta_title' => $r['meta_title'] ?? null,
            'meta_description' => $r['meta_description'] ?? null,
            'og_image_id' => $this->mapped('media', $r['og_image_id'] ?? null),
            'noindex' => (bool) ($r['noindex'] ?? false),
            'custom_code' => is_array($r['custom_code'] ?? null) ? $r['custom_code'] : null,
        ]);
        $post->save();

        $post->categories()->sync(array_values(array_filter(array_map(fn ($id) => $this->mapped('categories', $id), (array) ($r['categories'] ?? [])))));
        $post->tags()->sync(array_values(array_filter(array_map(fn ($id) => $this->mapped('tags', $id), (array) ($r['tags'] ?? [])))));

        $terms = array_values(array_unique(array_filter(array_map(fn ($id) => $this->mapped('terms', $id), (array) ($r['terms'] ?? [])))));

        if ($terms !== [] && Schema::hasTable('qalam_term_post')) {
            DB::table('qalam_term_post')->insert(array_map(fn ($term) => ['term_id' => $term, 'post_id' => $post->id], $terms));
        }

        $fields = is_array($r['fields'] ?? null) ? $r['fields'] : [];

        if ($fields !== [] && Schema::hasTable('qalam_field_values')) {
            ContentTypes::forget();
            $fields = $this->remapFields(ContentTypes::fieldsFor($type), $fields, false);
            DB::table('qalam_field_values')->insert(['post_id' => $post->id, 'values' => json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'created_at' => now(), 'updated_at' => now()]);
            Values::forget();
        }

        $created = $this->date($r['created_at'] ?? null);

        if ($created) {
            Post::query()->whereKey($post->id)->update(['created_at' => $created, 'updated_at' => $this->date($r['updated_at'] ?? null) ?? $created]);
        }

        if (! empty($r['parent_id']) || $fields !== []) {
            $this->maps['post_links'][(string) $post->id] = ['parent' => $r['parent_id'] ?? null, 'fields' => $fields !== []];
        }

        $this->map('posts', $r['id'] ?? '', $post->id);

        return true;
    }

    private function importMenus(array $r): ?bool
    {
        $name = trim((string) ($r['name'] ?? ''));

        if ($name === '') {
            return null;
        }

        $locale = $r['locale'] ?? null;

        if ($existing = Menu::query()->where('name', $name)->where('locale', $locale)->first()) {
            $this->map('menus', $r['id'] ?? '', $existing->id);

            return false;
        }

        $location = is_string($r['location'] ?? null) && ! Menu::query()->where('location', $r['location'])->where('locale', $locale)->exists() ? $r['location'] : null;
        $menu = Menu::query()->create(['name' => mb_substr($name, 0, 120), 'location' => $location, 'locale' => $locale]);
        $ids = [];
        $parents = [];

        foreach ((array) ($r['items'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $type = (string) ($item['type'] ?? 'custom');
            $target = match ($type) {
                'post', 'page' => $this->mapped('posts', $item['target_id'] ?? null),
                'category' => $this->mapped('categories', $item['target_id'] ?? null),
                'tag' => $this->mapped('tags', $item['target_id'] ?? null),
                default => null,
            };
            $url = is_string($item['url'] ?? null) ? $item['url'] : null;

            if ($target === null && $url === null) {
                continue;
            }

            $row = MenuItem::query()->create([
                'menu_id' => $menu->id,
                'parent_id' => null,
                'sort' => (int) ($item['sort'] ?? 0),
                'type' => $target === null ? 'custom' : $type,
                'target_id' => $target,
                'label' => mb_substr((string) ($item['label'] ?? ''), 0, 255),
                'url' => $target === null && $url !== null ? mb_substr($this->rewriter?->replaceUrl($url) ?? $url, 0, 500) : null,
                'open_new_tab' => (bool) ($item['open_new_tab'] ?? false),
            ]);
            $ids[(string) ($item['id'] ?? '')] = $row->id;
            $parents[$row->id] = $item['parent_id'] ?? null;
        }

        foreach ($parents as $id => $parent) {
            if ($parent !== null && isset($ids[(string) $parent])) {
                MenuItem::query()->whereKey($id)->update(['parent_id' => $ids[(string) $parent]]);
            }
        }

        $this->map('menus', $r['id'] ?? '', $menu->id);

        return true;
    }

    private function importSettings(array $r, array $state): ?bool
    {
        $group = (string) ($r['group'] ?? '');
        $key = (string) ($r['key'] ?? '');

        if (! $state['options']['settings'] || $group === '' || $key === '' || ExportFormat::privateSetting($group, $key)) {
            return null;
        }

        $value = ExportFormat::withoutSecrets($r['value'] ?? null);

        if ($this->rewriter) {
            $changed = false;
            $value = $this->rewriter->rewriteValue($value, $changed);
        }

        $existing = DB::table('settings')->where('group', $group)->where('key', $key)->first();

        if ($existing && is_array($value) && is_array($current = json_decode((string) $existing->value, true))) {
            $value = $this->keepSecrets($current, $value);
        }

        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        DB::table('settings')->updateOrInsert(['group' => $group, 'key' => $key], ['value' => $encoded, 'updated_at' => now()] + ($existing ? [] : ['created_at' => now()]));

        return ! $existing;
    }

    /** The imported value, with this site's own passwords and keys kept where the export had none. */
    private function keepSecrets(array $current, array $imported): array
    {
        foreach ($current as $key => $value) {
            if (is_string($key) && ExportFormat::isSecret($key)) {
                $imported[$key] = $value;
            } elseif (is_array($value) && is_array($imported[$key] ?? null)) {
                $imported[$key] = $this->keepSecrets($value, $imported[$key]);
            }
        }

        return $imported;
    }

    private function rewriteContent(array $content): array
    {
        if ($this->rewriter) {
            $changed = false;
            $content = $this->rewriter->rewriteNode($content, $changed);
        }

        $paths = (array) ($this->maps['paths'] ?? []);

        if ($paths === []) {
            return $content;
        }

        $json = (string) json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $json = strtr($json, array_combine(array_map(fn ($p) => '/'.$p, array_keys($paths)), array_map(fn ($p) => '/'.$p, array_values($paths))));

        return json_decode($json, true) ?: $content;
    }

    /** Field values with media (and, once every post exists, post) references mapped to this site's ids. */
    private function remapFields(array $fields, array $values, bool $posts): array
    {
        foreach ($fields as $name => $field) {
            if (! array_key_exists($name, $values) || $values[$name] === null) {
                continue;
            }

            $value = $values[$name];
            $values[$name] = match ($field['type'] ?? 'text') {
                'image', 'file' => $posts ? $value : $this->mapped('media', $value),
                'gallery' => $posts ? $value : array_values(array_filter(array_map(fn ($id) => $this->mapped('media', $id), (array) $value))),
                'relationship' => ! $posts ? $value : (is_array($value)
                    ? array_values(array_filter(array_map(fn ($id) => $this->mapped('posts', $id), $value)))
                    : $this->mapped('posts', $value)),
                'repeater' => array_map(fn ($row) => is_array($row) ? $this->remapFields(Values::subfields($field), $row, $posts) : $row, (array) $value),
                'flexible' => array_map(function ($row) use ($field, $posts) {
                    if (! is_array($row)) {
                        return $row;
                    }

                    $layout = Values::layouts($field)[$row['layout'] ?? ''] ?? null;

                    return $layout ? ['values' => $this->remapFields((array) ($layout['subfields'] ?? []), (array) ($row['values'] ?? []), $posts)] + $row : $row;
                }, (array) $value),
                default => $value,
            };
        }

        return $values;
    }

    private function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
