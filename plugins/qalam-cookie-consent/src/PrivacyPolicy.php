<?php

namespace QalamCookieConsent;

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Plugins\PluginManager;
use App\Support\Locales;
use Illuminate\Support\Str;

/**
 * Builds a privacy policy template from a short form, the cookie scan and the active plugins, and
 * saves it as a draft page in each site language. Every value goes into the editor document as plain
 * text, so the renderer escapes it and no HTML from the form reaches the page.
 */
final class PrivacyPolicy
{
    public const KEY = 'plugin.qalam-cookie-consent-privacy';

    public const COLLECTS = ['contact_forms', 'accounts', 'orders', 'newsletter', 'analytics', 'ads', 'comments'];

    public const RETENTION = ['6', '12', '24', '36', '60', 'law'];

    public const PLUGINS = [
        'qalam-forms' => 'contact_forms',
        'qalam-memberships' => 'accounts',
        'qalam-store' => 'orders',
        'qalam-newsletter' => 'newsletter',
        'qalam-analytics' => 'analytics',
        'qalam-ads' => 'ads',
        'qalam-comments' => 'comments',
    ];

    public const GATEWAYS = ['moyasar' => 'Moyasar', 'hyperpay' => 'HyperPay', 'tap' => 'Tap Payments', 'geidea' => 'Geidea'];

    private const TRACKERS = ['ga4' => 'Google Analytics', 'gtm' => 'Google Tag Manager', 'meta' => 'Meta Pixel', 'tiktok' => 'TikTok Pixel', 'snap' => 'Snapchat Pixel'];

    /** @return array{form: array, pages: array<string, int>, group: ?string} */
    public static function stored(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);
        $stored = is_array($stored) ? $stored : [];

        return [
            'form' => is_array($stored['form'] ?? null) ? $stored['form'] : [],
            'pages' => array_map('intval', array_filter(is_array($stored['pages'] ?? null) ? $stored['pages'] : [], 'is_numeric')),
            'group' => is_string($stored['group'] ?? null) ? $stored['group'] : null,
        ];
    }

    /** The form, prefilled from the last generation or from what the site already uses. */
    public static function defaults(): array
    {
        $collects = [];

        foreach (self::PLUGINS as $slug => $item) {
            if (self::active($slug)) {
                $collects[] = $item;
            }
        }

        $groups = Store::byCategory();

        if (isset($groups['analytics'])) {
            $collects[] = 'analytics';
        }

        if (isset($groups['marketing'])) {
            $collects[] = 'ads';
        }

        $gateway = self::active('qalam-payments') ? (string) app(PluginManager::class)->instance('qalam-payments')?->setting('gateway') : '';
        $site = app(Settings::class);

        return array_replace([
            'business' => (string) $site->get('general.site_title', ''),
            'email' => (string) $site->get('mail.from_address', ''),
            'address' => '',
            'country' => 'sa',
            'country_name' => '',
            'collects' => array_values(array_intersect(self::COLLECTS, $collects)),
            'processors' => self::GATEWAYS[$gateway] ?? '',
            'retention' => '24',
        ], self::stored()['form']);
    }

    /** The languages the site publishes in. */
    public static function locales(): array
    {
        return Locales::enabled();
    }

    /** Pages generated before that still exist, by language. @return array<string, Post> */
    public static function pages(): array
    {
        $pages = [];

        foreach (self::stored()['pages'] as $locale => $id) {
            $post = Post::query()->ofType(Post::TYPE_PAGE)->whereKey($id)->first();

            if ($post) {
                $pages[(string) $locale] = $post;
            }
        }

        return $pages;
    }

    /** Creates a draft page per site language, or updates the pages generated before. @return array<string, Post> */
    public static function generate(array $form, ?int $authorId = null): array
    {
        $form = self::clean($form);
        $stored = self::stored();
        $existing = self::pages();
        $group = $stored['group'] ?? (string) Str::ulid();
        $saved = [];

        foreach (self::locales() as $locale) {
            $values = [
                'title' => self::t('page_title', $locale),
                'content' => self::document($form, $locale),
            ];

            if (isset($existing[$locale])) {
                $existing[$locale]->update($values);
                $saved[$locale] = $existing[$locale];

                continue;
            }

            $saved[$locale] = Post::query()->create($values + [
                'type' => Post::TYPE_PAGE,
                'locale' => $locale,
                'translation_group' => $group,
                'status' => Post::DRAFT,
                'author_id' => $authorId,
            ]);
        }

        $pages = array_map(fn (Post $post) => $post->getKey(), $existing + $saved);
        app(Settings::class)->set(self::KEY, ['form' => $form, 'pages' => $pages, 'group' => $group]);

        return $saved;
    }

    public static function clean(array $form): array
    {
        $line = fn (mixed $value, int $max) => mb_substr(trim((string) preg_replace('/\s+/u', ' ', is_scalar($value) ? (string) $value : '')), 0, $max);

        return [
            'business' => $line($form['business'] ?? '', 150),
            'email' => filter_var(trim((string) ($form['email'] ?? '')), FILTER_VALIDATE_EMAIL) ?: '',
            'address' => $line($form['address'] ?? '', 300),
            'country' => ($form['country'] ?? 'sa') === 'other' ? 'other' : 'sa',
            'country_name' => $line($form['country_name'] ?? '', 80),
            'collects' => array_values(array_intersect(self::COLLECTS, (array) ($form['collects'] ?? []))),
            'processors' => $line($form['processors'] ?? '', 300),
            'retention' => in_array((string) ($form['retention'] ?? ''), self::RETENTION, true) ? (string) $form['retention'] : '24',
        ];
    }

    /** Third-party analytics and advertising services the scan, the cookie list and the active plugins point to. @return list<string> */
    public static function services(): array
    {
        $services = [];

        foreach (Store::byCategory() as $category => $rows) {
            if ($category !== 'necessary') {
                foreach ($rows as $row) {
                    $services[] = (string) $row['provider'];
                }
            }
        }

        foreach ((array) (Store::get()['result']['trackers'] ?? []) as $tracker) {
            if (is_array($tracker) && ($tracker['category'] ?? null) !== 'necessary') {
                $services[] = (string) ($tracker['provider'] ?? '');
            }
        }

        $analytics = self::active('qalam-analytics') ? app(PluginManager::class)->instance('qalam-analytics') : null;

        foreach (self::TRACKERS as $key => $name) {
            if ($analytics && filled($analytics->setting($key))) {
                $services[] = $name;
            }
        }

        $services = array_values(array_unique(array_filter(array_map('trim', $services), fn (string $name) => $name !== '')));
        sort($services, SORT_NATURAL | SORT_FLAG_CASE);

        return $services;
    }

    /** @return list<array{heading: string, paragraphs: list<string>, items: list<string>, after?: list<string>}> */
    public static function sections(array $form, string $locale): array
    {
        $form = self::clean($form);
        $t = fn (string $key, array $replace = []) => self::t($key, $locale, $replace);
        $sa = $form['country'] === 'sa';
        $name = $form['business'] !== '' ? $form['business'] : $t('we');
        $collects = $form['collects'];
        $sections = [];

        $sections[] = ['heading' => $t('h_intro'), 'paragraphs' => array_filter([
            $t('intro', ['name' => $name]),
            $sa ? $t('intro_pdpl') : ($form['country_name'] !== '' ? $t('intro_country', ['country' => $form['country_name']]) : null),
        ]), 'items' => []];

        $sections[] = ['heading' => $t('h_collect'), 'paragraphs' => [$t('collect')], 'items' => [
            ...array_map(fn (string $item) => $t('collect_'.$item), $collects),
            $t('collect_technical'),
        ]];

        $sections[] = ['heading' => $t('h_use'), 'paragraphs' => [$t($sa ? 'use_pdpl' : 'use')], 'items' => array_values(array_filter([
            $t('use_service'),
            array_intersect(['contact_forms', 'comments', 'accounts'], $collects) ? $t('use_reply') : null,
            in_array('orders', $collects, true) ? $t('use_orders') : null,
            in_array('newsletter', $collects, true) ? $t('use_newsletter') : null,
            in_array('analytics', $collects, true) ? $t('use_analytics') : null,
            in_array('ads', $collects, true) ? $t('use_ads') : null,
            $t('use_security'),
        ]))];

        $services = self::services();
        $sections[] = ['heading' => $t('h_cookies'), 'paragraphs' => array_filter([
            $t('cookies'),
            $services !== [] ? $t('cookies_services') : null,
        ]), 'items' => $services, 'after' => [$t('cookies_list'), CookieList::PLACEHOLDER]];

        if (in_array('orders', $collects, true) || $form['processors'] !== '') {
            $sections[] = ['heading' => $t('h_payments'), 'paragraphs' => [
                $form['processors'] !== '' ? $t('payments_processors', ['processors' => $form['processors']]) : $t('payments_offline'),
            ], 'items' => []];
        }

        $sections[] = ['heading' => $t('h_sharing'), 'paragraphs' => [$t('sharing')], 'items' => []];

        if ($sa) {
            $sections[] = ['heading' => $t('h_transfer'), 'paragraphs' => [$t('transfer_pdpl')], 'items' => []];
        }

        $sections[] = ['heading' => $t('h_retention'), 'paragraphs' => [
            $form['retention'] === 'law' ? $t('retention_law') : $t('retention', ['period' => $t('period_'.$form['retention'])]),
        ], 'items' => []];

        $sections[] = ['heading' => $t('h_rights'), 'paragraphs' => [$t($sa ? 'rights_pdpl' : 'rights')], 'items' => [
            $t('right_know'), $t('right_access'), $t('right_copy'), $t('right_correct'), $t('right_delete'), $t('right_withdraw'),
        ], 'after' => [$t($sa ? 'rights_complain_pdpl' : 'rights_complain')]];

        $sections[] = ['heading' => $t('h_security'), 'paragraphs' => [$t('security')], 'items' => []];
        $sections[] = ['heading' => $t('h_children'), 'paragraphs' => [$t('children')], 'items' => []];
        $sections[] = ['heading' => $t('h_changes'), 'paragraphs' => [$t('changes', ['date' => now()->toDateString()])], 'items' => []];

        $sections[] = ['heading' => $t('h_contact'), 'paragraphs' => [$t('contact')], 'items' => array_values(array_filter([
            $form['business'] !== '' ? $t('contact_name', ['name' => $form['business']]) : null,
            $form['email'] !== '' ? $t('contact_email', ['email' => $form['email']]) : null,
            $form['address'] !== '' ? $t('contact_address', ['address' => $form['address']]) : null,
        ]))];

        return array_map(fn (array $section) => ['paragraphs' => array_values($section['paragraphs'])] + $section, $sections);
    }

    /** The policy as an editor document of headings, paragraphs and lists made only of text nodes. */
    public static function document(array $form, string $locale): array
    {
        $paragraph = fn (string $text) => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]];
        $nodes = [];

        foreach (self::sections($form, $locale) as $section) {
            $nodes[] = ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => $section['heading']]]];

            foreach ($section['paragraphs'] as $text) {
                $nodes[] = $paragraph($text);
            }

            if ($section['items'] !== []) {
                $nodes[] = ['type' => 'bulletList', 'content' => array_map(fn (string $item) => ['type' => 'listItem', 'content' => [$paragraph($item)]], $section['items'])];
            }

            foreach ($section['after'] ?? [] as $text) {
                $nodes[] = $paragraph($text);
            }
        }

        return ['type' => 'doc', 'content' => $nodes];
    }

    private static function t(string $key, string $locale, array $replace = []): string
    {
        return (string) __('qalam-cookie-consent::messages.pp.'.$key, $replace, $locale === 'en' ? 'en' : 'ar');
    }

    private static function active(string $slug): bool
    {
        return app(PluginManager::class)->isActive($slug);
    }
}
