<?php

declare(strict_types=1);

namespace App\Themes;

use App\Core\Cache\ObjectCache;
use App\Core\Cache\PageCache;
use App\Core\Dates\QalamDate;
use App\Core\Security\Csp;
use App\Core\Settings\Settings;
use App\Core\Settings\SiteIdentity;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Themes\Twig\CacheTokenParser;
use Illuminate\Support\Str;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\SandboxExtension;
use Twig\Loader\FilesystemLoader;
use Twig\Sandbox\SecurityPolicy;
use Twig\TwigFilter;
use Twig\TwigFunction;

class TwigFactory
{
    public const TAGS = ['if', 'for', 'set', 'block', 'extends', 'include', 'embed', 'macro', 'import', 'from', 'with', 'apply', 'verbatim', 'autoescape', 'cache'];

    public const FILTERS = [
        'escape', 'e', 'raw', 'default', 'length', 'upper', 'lower', 'title', 'capitalize', 'trim', 'striptags', 'nl2br',
        'join', 'split', 'slice', 'first', 'last', 'keys', 'merge', 'reverse', 'replace', 'format', 'number_format',
        'round', 'abs', 'url_encode', 'json_encode', 'batch', 'column', 'qalam_date', 'qalam_time', 'excerpt', 'digits', 'region',
        'number', 'currency', 'percent', 'local_date',
    ];

    public const FUNCTIONS = [
        'range', 'cycle', 'min', 'max', 'include', 'block', 'parent',
        'qalam_credit', 'qalam_head', 'hook', 'partial', 'menu', 'setting', 'asset', 'url', 'trans', '__', 'dir', 'is_rtl', 'image', 'stylesheet', 'csp_nonce',
    ];

    public const PUBLIC_SETTING_GROUPS = ['general', 'appearance', 'seo'];

    public const PARTIAL_NAME = '~^[a-z0-9_-]+(/[a-z0-9_-]+)*$~';

    private const PARTIAL_DEPTH = 16;

    public function __construct(
        private readonly ThemeManager $themes,
        private readonly CreditBadge $badge,
        private readonly QalamDate $dates,
        private readonly Settings $settings,
        private readonly Head $head,
    ) {}

    /**
     * Templates are not checked on disk on every render outside debug mode. Compiled copies live in a
     * folder named after the theme, parent theme, plugin and core versions, so any update starts afresh.
     */
    public static function compiledFolder(Theme $theme): string
    {
        $plugins = app(PluginManager::class);
        $parts = [config('qalam.version'), $theme->slug, $theme->version(), $theme->parent?->slug, $theme->parent?->version()];

        foreach (array_keys($plugins->templatePaths()) as $slug) {
            $parts[] = $slug.'@'.$plugins->manifest($slug)?->version();
        }

        return substr(sha1(implode('|', $parts)), 0, 16);
    }

    /**
     * Drops every compiled template. Installing, updating or rolling back a theme or plugin calls it, so a
     * package re-installed with the same version number (or files changed by hand and then re-published)
     * is compiled afresh, and folders of older versions do not pile up.
     */
    public static function forgetCompiled(): void
    {
        rescue(fn () => \Illuminate\Support\Facades\File::deleteDirectory(storage_path('framework/twig')), null, false);
    }

    public function make(Theme $theme, array $tokens): Environment
    {
        $loader = new FilesystemLoader($theme->templatePaths());

        foreach (app(PluginManager::class)->templatePaths() as $slug => $path) {
            $loader->addPath($path, $slug);
        }

        if ($theme->parent) {
            foreach ($theme->parent->templatePaths() as $path) {
                $loader->addPath($path, 'parent');
            }
        }

        $twig = new Environment($loader, [
            'cache' => storage_path('framework/twig/'.self::compiledFolder($theme)),
            'auto_reload' => (bool) config('app.debug'),
            'autoescape' => 'html',
            'strict_variables' => false,
        ]);

        $twig->addTokenParser(new CacheTokenParser);

        $twig->addExtension(new SandboxExtension(
            new SecurityPolicy(self::TAGS, self::FILTERS, [], [], self::FUNCTIONS),
            true,
        ));

        $this->registerFilters($twig);
        $this->registerFunctions($twig, $theme, $tokens);

        return $twig;
    }

    private function registerFilters(Environment $twig): void
    {
        $twig->addFilter(new TwigFilter('qalam_date', fn ($date, bool $withTime = false) => $this->dates->format($date, $withTime)));
        $twig->addFilter(new TwigFilter('qalam_time', fn ($date) => $this->dates->time($date)));
        $twig->addFilter(new TwigFilter('number', fn ($value, ?int $decimals = null) => \App\Support\LocaleFormat::number($value, $decimals)));
        $twig->addFilter(new TwigFilter('currency', fn ($value, string $currency = 'SAR') => \App\Support\LocaleFormat::currency($value, $currency)));
        $twig->addFilter(new TwigFilter('percent', fn ($value, int $decimals = 0) => \App\Support\LocaleFormat::percent($value, $decimals)));
        $twig->addFilter(new TwigFilter('local_date', fn ($date, string $pattern = 'd MMMM y') => \App\Support\LocaleFormat::date($date, $pattern)));
        $twig->addFilter(new TwigFilter('excerpt', fn ($html, int $words = 30) => Str::words(qalam_plain_text((string) $html), $words)));
        $twig->addFilter(new TwigFilter(
            'region',
            fn (array $context, mixed $html, string $name) => (string) Hooks::applyTypedFilters('string|Stringable', 'theme.region.'.$name, (string) $html, $context),
            ['is_safe' => ['html'], 'needs_context' => true],
        ));
        $twig->addFilter(new TwigFilter('digits', function ($value) {
            $value = (string) $value;

            return $this->dates->settings()->numerals === 'arabic'
                ? \App\Core\Arabic\ArabicText::toArabicDigits($value)
                : $value;
        }));
    }

    private function registerFunctions(Environment $twig, Theme $theme, array $tokens): void
    {
        $twig->addFunction(new TwigFunction(
            'qalam_credit',
            fn () => $this->badge->render($theme->creditBadge(), $tokens['colors']['footer_bg'] ?? null),
            ['is_safe' => ['html']],
        ));

        $twig->addFunction(new TwigFunction(
            'qalam_head',
            fn (array $context) => Csp::addNonce($this->head->render($theme, $tokens, $context['seo'] ?? [])),
            ['is_safe' => ['html'], 'needs_context' => true],
        ));

        $twig->addFunction(new TwigFunction(
            'hook',
            function (Environment $env, array $context, string $name, array $data = []) {
                $html = '';

                foreach (app(PluginManager::class)->partials($name) as $template) {
                    try {
                        $html .= $env->render($template, array_merge($context, $data));
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }

                $context = array_merge($context, $data);
                $languages = LanguageLinks::region($name, $context);

                return Csp::addNonce((string) Hooks::applyFilters('theme.'.$name, $name === 'before_content' ? $languages.$html : $html.$languages, $context));
            },
            ['is_safe' => ['html'], 'needs_environment' => true, 'needs_context' => true],
        ));

        $depth = 0;

        $twig->addFunction(new TwigFunction(
            'partial',
            function (Environment $env, array $context, string $name, array $data = []) use (&$depth) {
                if (preg_match(self::PARTIAL_NAME, $name) !== 1) {
                    return '';
                }

                if ($depth >= self::PARTIAL_DEPTH) {
                    throw new RuntimeError(sprintf('Theme partials nest more than %d levels deep at "%s".', self::PARTIAL_DEPTH, $name));
                }

                $context = array_merge($context, $data);
                $template = 'partials/'.$name.'.twig';
                $depth++;

                try {
                    $html = $env->getLoader()->exists($template) ? $env->render($template, $context) : '';
                } finally {
                    $depth--;
                }

                return (string) Hooks::applyTypedFilters('string|Stringable', 'theme.partial.'.$name, $html, $name, $context);
            },
            ['is_safe' => ['html'], 'needs_environment' => true, 'needs_context' => true],
        ));

        $twig->addFunction(new TwigFunction('image', fn ($image, array $options = []) => is_array($image) ? \App\Core\Media\ResponsiveImages::tag($image, $options) : '', ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('menu', fn (string $location) => $this->menu($location)));
        $twig->addFunction(new TwigFunction('setting', fn (string $key, $default = null) => $this->setting($key, $default)));
        $twig->addFunction(new TwigFunction('asset', fn (string $path) => $this->themes->assetUrl($theme, $path)));
        $twig->addFunction(new TwigFunction('stylesheet', fn (string $path) => ThemeAssets::stylesheet($theme, $this->themes->assetUrl($theme, $path)), ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('url', fn (string $path = '') => ViewData::link($path)));
        $twig->addFunction(new TwigFunction('trans', fn (string $key, array $replace = []) => self::translate($key, $replace)));
        $twig->addFunction(new TwigFunction('__', fn (string $key, array $replace = []) => self::translate($key, $replace)));
        $twig->addFunction(new TwigFunction('dir', fn (?string $locale = null) => qalam_dir($locale)));
        $twig->addFunction(new TwigFunction('is_rtl', fn (?string $locale = null) => qalam_dir($locale) === 'rtl'));
        $twig->addFunction(new TwigFunction('csp_nonce', fn () => Csp::nonce()));
    }

    private function setting(string $key, mixed $default): mixed
    {
        $group = Str::before($key, '.');

        if (! in_array($group, self::PUBLIC_SETTING_GROUPS, true)) {
            return $default;
        }

        // Title, tagline, description and footer text follow the page language and the `site.identity` filter.
        $field = array_search($key, array_column(SiteIdentity::FIELDS, 0, null), true);

        if ($field !== false) {
            $value = SiteIdentity::get()[array_keys(SiteIdentity::FIELDS)[$field]];

            return $value === '' && $default !== null ? $default : $value;
        }

        return $this->settings->get($key, $default);
    }

    /**
     * The menu for a location in the current locale. The built tree is kept in the object cache per
     * location, locale and host; the menus group follows the page-cache generation, so every content,
     * menu, settings or plugin change (which all flush the page cache) also retires it.
     */
    private function menu(string $location): array
    {
        $host = strtolower(request()->getHttpHost());

        if (! in_array($host, app(PageCache::class)->hosts(), true)) {
            return $this->markActive($this->buildMenu($location), rtrim(url()->current(), '/'));
        }

        $items = app(ObjectCache::class)->remember('menus', [$location, app()->getLocale(), $host], 86400, fn () => $this->buildMenu($location));

        return $this->markActive(is_array($items) ? $items : [], rtrim(url()->current(), '/'));
    }

    private function buildMenu(string $location): array
    {
        $menu = Menu::query()->where('location', $location)->where('locale', app()->getLocale())->first()
            ?? Menu::query()->where('location', $location)->where('locale', $this->settings->get('general.default_locale', config('app.locale')))->first();

        if (! $menu) {
            return [];
        }

        // Items whose post/page is not published (or whose target is gone) are left out, with their sub-items.
        $map = function (MenuItem $item) use (&$map): array {
            return [
                'label' => $item->displayLabel(),
                'url' => $item->href(),
                'target' => $item->open_new_tab ? '_blank' : null,
                'children' => $item->children->filter(fn (MenuItem $child) => $child->hasTarget())->map($map)->values()->all(),
            ];
        };

        return $menu->tree(publishedOnly: true)->filter(fn (MenuItem $item) => $item->hasTarget())->map($map)->values()->all();
    }

    private function markActive(array $items, string $current): array
    {
        return array_map(fn (array $item) => array_merge($item, [
            'active' => rtrim((string) $item['url'], '/') === $current,
            'children' => $this->markActive($item['children'] ?? [], $current),
        ]), $items);
    }

    public static function translate(string $key, array $replace = []): string
    {
        $line = __($key, $replace);

        if (! array_key_exists('count', $replace) || ! is_string($line) || ! str_contains((string) __($key), '|')) {
            return (string) $line;
        }

        $count = (int) strtr((string) $replace['count'], ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', ',' => '', '٬' => '']);

        return trans_choice($key, $count, $replace);
    }
}
