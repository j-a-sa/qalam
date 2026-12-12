<?php

declare(strict_types=1);

namespace App\Kits;

use App\Core\Cache\PageCache;
use App\Core\Content\BulkContent;
use App\Core\Settings\Settings;
use App\Marketplace\MarketInstaller;
use App\Models\Menu;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Themes\ThemeManager;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * A site kit is a ready site type (store, clinic…): a theme, the plugins it needs, the plugins'
 * example content and the pages that show it, described by a file in resources/kits.
 */
class SiteKits
{
    public const LOCALES = ['ar', 'en'];

    private const IDENTITY = ['general.site_title', 'general.tagline'];

    public function __construct(
        private readonly PluginManager $plugins,
        private readonly ThemeManager $themes,
        private readonly Settings $settings,
    ) {}

    /** @return array<string, array> */
    public function all(): array
    {
        $kits = [];

        foreach (glob(resource_path('kits/*.json')) ?: [] as $file) {
            $kit = json_decode((string) file_get_contents($file), true);

            if (is_array($kit) && is_string($kit['theme'] ?? null) && is_array($kit['plugins'] ?? null)) {
                $kits[basename($file, '.json')] = $kit + ['settings' => [], 'pages' => [], 'content' => []];
            }
        }

        return $kits;
    }

    public function find(string $slug): ?array
    {
        return $this->all()[$slug] ?? null;
    }

    /**
     * A plugin that cannot be installed or switched on (one that needs a newer Qalam, say) is skipped and
     * reported; the rest of the kit still applies.
     *
     * @return array{theme: string, plugins: list<string>, skipped: array<string, string>, samples: array<string, int>, pages: int}
     */
    public function apply(string $slug, bool $fromMarket = false): array
    {
        return BulkContent::run(fn () => $this->applyKit($slug, $fromMarket));
    }

    /** @return array{theme: string, plugins: list<string>, skipped: array<string, string>, samples: array<string, int>, pages: int} */
    private function applyKit(string $slug, bool $fromMarket): array
    {
        $kit = $this->find($slug) ?? throw new RuntimeException("Unknown site kit: {$slug}");

        $skipped = $this->install($kit, $fromMarket);
        $skipped += $this->activate(array_values(array_diff($kit['plugins'], array_keys($skipped))));
        $active = array_values(array_diff($kit['plugins'], array_keys($skipped)));

        $this->themes->activate($kit['theme']);
        $this->settings->setMany($this->identity($kit['settings']) + ['kits.current' => $slug]);

        $samples = [];
        $links = [];

        foreach ($active as $plugin) {
            $items = array_map(fn ($item) => self::withImagePath($item), array_values((array) ($kit['content'][$plugin] ?? [])));
            $result = $this->plugins->instance($plugin)?->sampleContent($items) ?? [];
            $samples[$plugin] = (int) ($result['count'] ?? 0);

            if (isset($result['link']['url'], $result['link']['labels'])) {
                $links[] = $result['link'];
            }
        }

        if (! collect($kit['pages'])->contains(fn ($page) => (bool) ($page['front'] ?? false))) {
            $this->settings->setMany(['reading.front_page' => 'posts']);
        }

        $pages = $this->pages($slug, $kit['pages']);
        $this->menus($pages, $links);
        app(PageCache::class)->flush();

        return ['theme' => $kit['theme'], 'plugins' => $active, 'skipped' => $skipped, 'samples' => $samples, 'pages' => count($pages)];
    }

    /** Outside the public demo, a kit's sample name and tagline replace only an empty value or another kit's sample one. */
    private function identity(array $settings): array
    {
        if (config('qalam.demo.enabled')) {
            return $settings;
        }

        foreach (self::IDENTITY as $key) {
            if (! array_key_exists($key, $settings)) {
                continue;
            }

            $current = trim((string) $this->settings->get($key, ''));
            $samples = collect($this->all())->map(fn (array $kit) => trim((string) ($kit['settings'][$key] ?? '')))->filter()->all();

            if ($current !== '' && ! in_array($current, $samples, true)) {
                unset($settings[$key]);
            }
        }

        return $settings;
    }

    /** A sample item's "image" (a photo in resources/demo-images) becomes "image_path", the file the plugin copies. */
    public static function withImagePath(mixed $item): mixed
    {
        if (is_array($item) && is_string($item['image'] ?? null) && preg_match('/^[a-z0-9\-]+\.jpg$/', $item['image'])) {
            $path = resource_path('demo-images/'.$item['image']);
            $item['image_path'] = is_file($path) ? $path : null;
        }

        return $item;
    }

    /**
     * Activates in rounds, so a plugin that needs another one in the kit waits for it whatever the order.
     *
     * @return array<string, string> the plugins that could not be switched on, with the reason
     */
    private function activate(array $plugins): array
    {
        $pending = array_values(array_filter($plugins, fn (string $p) => ! $this->plugins->isActive($p)));
        $errors = [];

        while ($pending !== []) {
            $errors = [];

            foreach ($pending as $plugin) {
                if (($problems = $this->plugins->activate($plugin)) !== []) {
                    $errors[$plugin] = implode(' ', $problems);
                }
            }

            if (count($errors) === count($pending)) {
                break;
            }

            $pending = array_keys($errors);
        }

        return $errors;
    }

    /** @return array<string, string> the plugins that are not installed and could not be, with the reason */
    private function install(array $kit, bool $fromMarket): array
    {
        $missing = fn () => array_values(array_filter($kit['plugins'], fn (string $p) => ! $this->plugins->manifest($p)));
        $skipped = [];

        if ($fromMarket) {
            $market = app(MarketInstaller::class);

            // The theme first: without it the kit stops, and no plugin should have been installed for nothing.
            if (! $this->themes->find($kit['theme'])) {
                $market->install($kit['theme'], 'theme');
                $this->themes->refresh();
            }

            foreach ($missing() as $plugin) {
                try {
                    $market->install($plugin, 'plugin');
                } catch (Throwable $e) {
                    $skipped[$plugin] = $e->getMessage();
                }
            }

            $this->plugins->refresh();
            $this->themes->refresh();
        }

        if (! $this->themes->find($kit['theme'])) {
            throw new RuntimeException('Not installed: '.$kit['theme']);
        }

        foreach ($missing() as $plugin) {
            $skipped[$plugin] ??= 'Not installed.';
        }

        return $skipped;
    }

    /**
     * Pages a kit made are remembered ("kits.pages", "<kit>/<page>" => Arabic page id), so applying the kit
     * again reuses them and another kit with a page of the same name still gets its own.
     *
     * @return array<string, array{ids: array<string, int>, menu: bool}> the pages made now
     */
    private function pages(string $kit, array $pages): array
    {
        $author = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'admin'))->orderBy('id')->value('id');
        $registry = (array) $this->settings->get('kits.pages', []);
        $made = [];

        foreach ($pages as $i => $page) {
            $slug = (string) ($page['slug'] ?? '');
            $key = $kit.'/'.$slug;

            if ($slug === '' || ! isset($page['title']['ar'])) {
                continue;
            }

            $existing = isset($registry[$key]) ? Post::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereKey($registry[$key])->value('id') : null;

            if ($existing) {
                if ($page['front'] ?? false) {
                    $this->settings->setMany(['reading.front_page' => 'page', 'reading.front_page_id' => $existing]);
                }

                continue;
            }

            $group = (string) Str::ulid();
            $ids = [];

            foreach (self::LOCALES as $locale) {
                if (! isset($page['title'][$locale])) {
                    continue;
                }

                $blocks = array_map(fn (array $b) => ['type' => 'customBlock', 'attrs' => ['id' => $b['id'], 'config' => $b['config'] ?? []]], $page['blocks'][$locale] ?? []);

                $ids[$locale] = Post::query()->create([
                    'type' => Post::TYPE_PAGE,
                    'locale' => $locale,
                    'translation_group' => $group,
                    'title' => $page['title'][$locale],
                    'slug' => $locale === 'ar' ? $slug : null,
                    'content' => ['type' => 'doc', 'content' => $blocks],
                    'status' => Post::PUBLISHED,
                    'published_at' => now(),
                    'author_id' => $author,
                    'menu_order' => $i,
                ])->getKey();
            }

            if (($page['front'] ?? false) && isset($ids['ar'])) {
                $this->settings->setMany(['reading.front_page' => 'page', 'reading.front_page_id' => $ids['ar']]);
            }

            $made[$slug] = ['ids' => $ids, 'menu' => (bool) ($page['menu'] ?? false)];
            $registry[$key] = $ids['ar'] ?? null;
        }

        $this->settings->set('kits.pages', $registry);

        return $made;
    }

    private function menus(array $pages, array $links): void
    {
        foreach (self::LOCALES as $locale) {
            $menu = Menu::query()->firstOrCreate(['location' => 'primary', 'locale' => $locale], ['name' => 'القائمة الرئيسية ('.$locale.')']);
            $sort = (int) $menu->items()->max('sort') + 1;

            foreach ($links as $link) {
                if (isset($link['labels'][$locale]) && ! $menu->items()->where('url', $link['url'])->exists()) {
                    $menu->items()->create(['sort' => $sort++, 'type' => 'custom', 'target_id' => null, 'label' => $link['labels'][$locale], 'url' => $link['url'], 'open_new_tab' => false]);
                }
            }

            foreach ($pages as $page) {
                if ($page['menu'] && isset($page['ids'][$locale])) {
                    $menu->items()->create(['sort' => $sort++, 'type' => 'page', 'target_id' => $page['ids'][$locale], 'label' => null, 'url' => null, 'open_new_tab' => false]);
                }
            }
        }
    }
}
