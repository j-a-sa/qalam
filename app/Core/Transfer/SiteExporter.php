<?php

declare(strict_types=1);

namespace App\Core\Transfer;

use App\Core\Settings\Settings;
use App\Models\Category;
use App\Models\Media;
use App\Models\Menu;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Writes the whole site in the open export format, a chunk at a time: next() writes up to CHUNK records
 * of the current collection to its JSON Lines file, finish() adds the manifest and the media files and
 * builds the ZIP. Everything between steps lives in the state array, so a tool run can resume it.
 */
final class SiteExporter
{
    public const CHUNK = 200;

    public const KEEP = 3;

    private const TABLES = [
        'users' => 'users',
        'categories' => 'categories',
        'tags' => 'tags',
        'content_types' => 'qalam_content_types',
        'field_groups' => 'qalam_field_groups',
        'taxonomies' => 'qalam_taxonomies',
        'terms' => 'qalam_terms',
        'media' => 'media',
        'posts' => 'posts',
        'menus' => 'menus',
        'settings' => 'settings',
    ];

    public static function directory(): string
    {
        return storage_path('app/qalam/exports');
    }

    /** @return array{dir: string, index: int, last_id: int, counts: array<string, int>, files: int} */
    public static function start(): array
    {
        $dir = self::directory().'/work-'.Str::lower(Str::random(12));
        File::ensureDirectoryExists($dir, 0755, true);

        return ['dir' => $dir, 'index' => 0, 'last_id' => 0, 'counts' => array_fill_keys(ExportFormat::COLLECTIONS, 0), 'files' => 0];
    }

    public static function total(): int
    {
        $total = 0;

        foreach (self::TABLES as $table) {
            $total += Schema::hasTable($table) ? DB::table($table)->count() : 0;
        }

        return $total;
    }

    /** Writes the next chunk. Returns how many rows it read and whether every collection is done. */
    public function next(array &$state): array
    {
        $index = (int) $state['index'];

        if ($index >= count(ExportFormat::COLLECTIONS)) {
            return [0, true];
        }

        $collection = ExportFormat::COLLECTIONS[$index];
        $file = $state['dir'].'/'.ExportFormat::file($collection);
        $table = self::TABLES[$collection];
        $rows = Schema::hasTable($table)
            ? DB::table($table)->where('id', '>', (int) $state['last_id'])->orderBy('id')->limit(self::CHUNK)->pluck('id')->all()
            : [];

        $lines = '';
        $written = 0;

        foreach ($this->records($collection, $rows, $state) as $record) {
            $lines .= json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
            $written++;
        }

        File::append($file, $lines);
        $state['counts'][$collection] = (int) ($state['counts'][$collection] ?? 0) + $written;

        if (count($rows) < self::CHUNK) {
            $state['index'] = $index + 1;
            $state['last_id'] = 0;
        } else {
            $state['last_id'] = (int) end($rows);
        }

        return [count($rows), $state['index'] >= count(ExportFormat::COLLECTIONS)];
    }

    /** Builds the ZIP and removes the working folder. Returns the path of the ZIP. */
    public function finish(array &$state): string
    {
        $dir = (string) $state['dir'];
        $zipPath = self::directory().'/qalam-export-'.now()->format('Y-m-d-His').'-'.Str::lower(Str::random(6)).'.zip';
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException(__('transfer.errors.zip'));
        }

        $listed = $dir.'/media-files.txt';
        $files = 0;

        foreach (is_file($listed) ? (array) file($listed, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
            [$disk, $path] = explode("\t", $line, 2) + [1 => ''];
            $files += $this->addMedia($zip, $disk, $path) ? 1 : 0;
        }

        $state['files'] = $files;

        foreach (ExportFormat::COLLECTIONS as $collection) {
            $file = $dir.'/'.ExportFormat::file($collection);
            $zip->addFromString(ExportFormat::file($collection), is_file($file) ? (string) file_get_contents($file) : '');
        }

        $zip->addFromString(ExportFormat::MANIFEST, json_encode($this->manifest($state), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        if (! $zip->close()) {
            throw new RuntimeException(__('transfer.errors.zip'));
        }

        File::deleteDirectory($dir);
        self::prune();

        return $zipPath;
    }

    public static function discard(array $state): void
    {
        $dir = (string) ($state['dir'] ?? '');

        if ($dir !== '' && str_starts_with($dir, self::directory().'/work-')) {
            File::deleteDirectory($dir);
        }
    }

    /** @return list<array{name: string, size: int, time: int}> the exports kept on the server, newest first */
    public static function exports(): array
    {
        $files = glob(self::directory().'/qalam-export-*.zip') ?: [];
        $list = array_map(fn (string $file) => ['name' => basename($file), 'size' => (int) filesize($file), 'time' => (int) filemtime($file)], $files);
        usort($list, fn ($a, $b) => strcmp($b['name'], $a['name']));

        return $list;
    }

    /** The full path of a kept export, or null when the name is not one of them. */
    public static function path(string $name): ?string
    {
        if (! preg_match('/^qalam-export-[0-9-]+-[a-z0-9]{6}\.zip$/', $name)) {
            return null;
        }

        $path = self::directory().'/'.$name;

        return is_file($path) ? $path : null;
    }

    private static function prune(): void
    {
        foreach (array_slice(self::exports(), self::KEEP) as $old) {
            File::delete(self::directory().'/'.$old['name']);
        }

        foreach (glob(self::directory().'/work-*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (filemtime($dir) < now()->subDay()->getTimestamp()) {
                File::deleteDirectory($dir);
            }
        }
    }

    private function manifest(array $state): array
    {
        return [
            'format' => ExportFormat::NAME,
            'version' => ExportFormat::VERSION,
            'qalam' => (string) config('qalam.version'),
            'exported_at' => now()->toIso8601String(),
            'site' => [
                'name' => (string) app(Settings::class)->get('general.site_title', config('app.name')),
                'url' => rtrim((string) config('app.url'), '/'),
                'default_locale' => (string) config('app.locale'),
                'locales' => array_keys((array) config('qalam.locales')),
            ],
            'collections' => array_map(fn (string $c) => ['name' => $c, 'file' => ExportFormat::file($c), 'count' => (int) ($state['counts'][$c] ?? 0)], ExportFormat::COLLECTIONS),
            'media_files' => (int) ($state['files'] ?? 0),
        ];
    }

    /** @return iterable<array> */
    private function records(string $collection, array $ids, array &$state): iterable
    {
        if ($ids === []) {
            return [];
        }

        return match ($collection) {
            'users' => User::query()->whereKey($ids)->orderBy('id')->get()->map(fn (User $u) => $this->user($u)),
            'categories' => Category::query()->whereKey($ids)->orderBy('id')->get()->map(fn (Category $c) => self::pick($c, ['id', 'locale', 'name', 'slug', 'description', 'parent_id', 'created_at'])),
            'tags' => Tag::query()->whereKey($ids)->orderBy('id')->get()->map(fn (Tag $t) => self::pick($t, ['id', 'locale', 'name', 'slug', 'created_at'])),
            'content_types', 'field_groups', 'taxonomies', 'terms' => DB::table(self::TABLES[$collection])->whereIn('id', $ids)->orderBy('id')->get()->map(fn ($row) => self::row($row, ['supports', 'locations', 'fields', 'types'])),
            'media' => $this->media($ids, $state),
            'posts' => $this->posts($ids),
            'menus' => Menu::query()->whereKey($ids)->with(['items' => fn ($q) => $q->reorder()->orderBy('id')])->orderBy('id')->get()->map(fn (Menu $m) => self::pick($m, ['id', 'name', 'location', 'locale']) + [
                'items' => $m->items->map(fn ($i) => self::pick($i, ['id', 'parent_id', 'sort', 'type', 'target_id', 'label', 'url', 'open_new_tab']))->values()->all(),
            ]),
            'settings' => $this->settings($ids),
        };
    }

    private function user(User $user): array
    {
        return self::pick($user, ['id', 'name', 'email', 'slug', 'bio', 'locale', 'created_at']) + ['roles' => $user->getRoleNames()->values()->all()];
    }

    private function media(array $ids, array &$state): array
    {
        $records = [];
        $listed = '';

        foreach (Media::query()->whereKey($ids)->orderBy('id')->get() as $media) {
            $records[] = self::pick($media, ['id', 'path', 'filename', 'original_name', 'mime', 'size', 'width', 'height', 'alt', 'caption', 'variants', 'formats', 'folder', 'uploaded_by', 'created_at']);

            foreach (array_unique($media->storedPaths()) as $path) {
                $listed .= $media->disk."\t".$path."\n";
            }
        }

        if ($listed !== '') {
            File::append($state['dir'].'/media-files.txt', $listed);
        }

        return $records;
    }

    private function posts(array $ids): array
    {
        $terms = Schema::hasTable('qalam_term_post')
            ? DB::table('qalam_term_post')->whereIn('post_id', $ids)->orderBy('term_id')->get()->groupBy('post_id')
            : collect();
        $fields = Schema::hasTable('qalam_field_values')
            ? DB::table('qalam_field_values')->whereIn('post_id', $ids)->pluck('values', 'post_id')
            : collect();
        $records = [];

        foreach (Post::query()->whereKey($ids)->with(['categories:id', 'tags:id'])->orderBy('id')->get() as $post) {
            $values = $fields[$post->id] ?? null;
            $records[] = self::pick($post, [
                'id', 'type', 'locale', 'direction', 'translation_group', 'title', 'slug', 'excerpt', 'content', 'status', 'published_at',
                'author_id', 'parent_id', 'template', 'menu_order', 'featured_media_id', 'meta_title', 'meta_description', 'og_image_id',
                'noindex', 'custom_code', 'created_at', 'updated_at',
            ]) + [
                'categories' => $post->categories->pluck('id')->sort()->values()->all(),
                'tags' => $post->tags->pluck('id')->sort()->values()->all(),
                'terms' => isset($terms[$post->id]) ? $terms[$post->id]->pluck('term_id')->map(fn ($id) => (int) $id)->values()->all() : [],
                'fields' => is_string($values) ? (json_decode($values, true) ?: (object) []) : (object) [],
            ];
        }

        return $records;
    }

    private function settings(array $ids): array
    {
        $records = [];

        foreach (DB::table('settings')->whereIn('id', $ids)->orderBy('id')->get() as $row) {
            if (ExportFormat::privateSetting((string) $row->group, (string) $row->key)) {
                continue;
            }

            $records[] = ['group' => (string) $row->group, 'key' => (string) $row->key, 'value' => ExportFormat::withoutSecrets(json_decode((string) $row->value, true))];
        }

        return $records;
    }

    private function addMedia(ZipArchive $zip, string $disk, string $path): bool
    {
        if ($path === '' || str_contains($path, '..')) {
            return false;
        }

        try {
            $storage = Storage::disk($disk);
            $name = ExportFormat::MEDIA_DIR.ltrim($path, '/');

            if ($zip->locateName($name) !== false || ! $storage->exists($path)) {
                return false;
            }

            $local = $storage->path($path);
            $added = is_file($local) ? $zip->addFile($local, $name) : $zip->addFromString($name, (string) $storage->get($path));

            if ($added) {
                $zip->setCompressionName($name, ZipArchive::CM_STORE);
            }

            return $added;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    private static function pick(Model $model, array $keys): array
    {
        $out = [];

        foreach ($keys as $key) {
            $value = $model->getAttribute($key);
            $out[$key] = $value instanceof DateTimeInterface ? $value->format(DATE_ATOM) : $value;
        }

        return $out;
    }

    private static function row(object $row, array $json): array
    {
        $out = [];

        foreach ((array) $row as $key => $value) {
            $out[$key] = in_array($key, $json, true) && is_string($value) ? json_decode($value, true) : $value;
        }

        return $out;
    }
}
