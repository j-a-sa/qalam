<?php

namespace QalamSeo;

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Themes\ViewData;

class Schema
{
    public function __construct(private readonly Plugin $plugin, private readonly Settings $settings) {}

    public function graph(array $seo): array
    {
        $site = url('/');
        $siteName = (string) $this->settings->get('general.site_title', config('app.name'));
        $org = $this->organization($site, $siteName);

        $graph = [
            $org,
            array_filter([
                '@type' => 'WebSite',
                '@id' => $site.'#website',
                'url' => $site,
                'name' => $siteName,
                'inLanguage' => $seo['locale'] ?? app()->getLocale(),
                'publisher' => ['@id' => $org['@id']],
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => url('/search').'?q={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ]),
        ];

        $post = isset($seo['post_id']) ? Post::query()->with(['author', 'categories', 'featuredMedia'])->find($seo['post_id']) : null;

        if ($post && $post->type === Post::TYPE_POST) {
            $graph[] = array_filter([
                '@type' => 'BlogPosting',
                '@id' => ($seo['canonical'] ?? url()->current()).'#article',
                'headline' => mb_substr((string) $post->title, 0, 110),
                'description' => $seo['description'] ?? null,
                'image' => $seo['image'] ?? null,
                'datePublished' => $seo['published_time'] ?? null,
                'dateModified' => $seo['modified_time'] ?? null,
                'inLanguage' => $post->locale,
                'mainEntityOfPage' => $seo['canonical'] ?? null,
                'author' => $post->author ? ['@type' => 'Person', 'name' => $post->author->name] : ['@id' => $org['@id']],
                'publisher' => ['@id' => $org['@id']],
                'articleSection' => $post->categories->first()?->name,
            ]);

            if ($this->plugin->setting('breadcrumbs', true)) {
                $items = [['name' => $siteName, 'item' => $site]];

                if ($category = $post->categories->first()) {
                    $items[] = ['name' => $category->name, 'item' => url('/category/'.$category->slug)];
                }

                $items[] = ['name' => $post->title, 'item' => ViewData::postUrl($post)];

                $graph[] = [
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => array_map(fn ($item, $i) => ['@type' => 'ListItem', 'position' => $i + 1] + $item, $items, array_keys($items)),
                ];
            }
        } elseif ($post) {
            $graph[] = array_filter([
                '@type' => 'WebPage',
                '@id' => ($seo['canonical'] ?? url()->current()).'#webpage',
                'url' => $seo['canonical'] ?? null,
                'name' => $post->title,
                'description' => $seo['description'] ?? null,
                'inLanguage' => $post->locale,
                'isPartOf' => ['@id' => $site.'#website'],
            ]);
        }

        return ['@context' => 'https://schema.org', '@graph' => array_values($graph)];
    }

    private function organization(string $site, string $siteName): array
    {
        $type = in_array($this->plugin->setting('org_type'), ['Organization', 'LocalBusiness', 'Person'], true) ? $this->plugin->setting('org_type') : 'Organization';
        $logo = trim((string) $this->plugin->setting('org_logo'));
        $social = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $this->plugin->setting('social'))), fn ($u) => filter_var($u, FILTER_VALIDATE_URL)));
        $city = trim((string) $this->plugin->setting('city'));

        return (array) Hooks::applyFilters('qalam-seo.organization', array_filter([
            '@type' => $type,
            '@id' => $site.'#organization',
            'name' => trim((string) $this->plugin->setting('org_name')) ?: $siteName,
            'url' => $site,
            'logo' => $logo !== '' && $type !== 'Person' ? $logo : null,
            'image' => $logo !== '' && $type === 'Person' ? $logo : null,
            'telephone' => trim((string) $this->plugin->setting('phone')) ?: null,
            'address' => $city !== '' ? ['@type' => 'PostalAddress', 'addressLocality' => $city, 'addressCountry' => 'SA'] : null,
            'sameAs' => $social ?: null,
        ]));
    }
}
