<?php

declare(strict_types=1);

namespace App\Content;

use App\Filament\Pages\Content\PermalinkSettings;
use App\Filament\Pages\Content\SearchSettings;
use App\Filament\Pages\Content\SiteOptions;
use App\Filament\Resources\Content\Groups\FieldGroupResource;
use App\Filament\Resources\Content\Taxonomies\TaxonomyResource;
use App\Filament\Resources\Content\Types\ContentTypeResource;
use App\Models\Post;
use App\Plugins\Hooks;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Illuminate\Support\ServiceProvider;

class ContentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        ContentEvents::register();

        Hooks::filter('admin.hubs', fn (array $hubs) => $hubs + ['content-model' => [
            'label' => __('fields.hub'),
            'icon' => 'heroicon-o-rectangle-group',
            'group' => __('admin.nav.system'),
            'sort' => 77,
            'items' => [
                ['page' => ContentTypeResource::class],
                ['page' => TaxonomyResource::class],
                ['page' => FieldGroupResource::class],
                ['page' => SiteOptions::class],
                ['page' => PermalinkSettings::class],
                ['page' => SearchSettings::class],
            ],
        ]]);
        Hooks::filter('admin.post_form.main', fn (array $components, string $type) => [...$components, ...FormBuilder::components($type, 'main')]);
        Hooks::filter('admin.post_form.side', fn (array $components, string $type) => [
            ...$components,
            ...($type === ContentTypes::ENTRY ? array_filter([self::typeSelector(), Taxonomies::formGroup()]) : []),
            ...FormBuilder::components($type, 'side'),
        ]);
        Hooks::filter('post.url', fn (string $url, Post $post) => Frontend::url($url, $post));
        Hooks::filter('theme.post', function (array $data, Post $post) {
            $data['fields'] = Frontend::locked($post) ? [] : Values::forTheme($post);
            $data['terms'] = Taxonomies::forTheme($post);

            if ($type = ContentTypes::type($post->type)) {
                $data['type_name'] = $type->name;
            }

            return $data;
        });
        Hooks::filter('post.content', fn (string $html) => (string) Hooks::applyTypedFilters('string|Stringable', 'content.blocks', $html), 15);
        Hooks::filter('post.content', fn (string $html, Post $post) => Frontend::display($html, $post), 30);
        Hooks::filter('frontend.not_found', fn ($value, $request) => Frontend::resolve($value, $request), 20);
        Hooks::filter('sitemap.urls', fn (array $urls) => Taxonomies::sitemap(Frontend::sitemap($urls)));
        Hooks::action('post.duplicated', fn (Post $copy, Post $original) => self::duplicate($copy, $original));
        Hooks::filter('theme.context', fn (array $context) => array_key_exists('options', $context) ? $context : $context + ['options' => Options::forTheme()]);
    }

    public static function duplicate(Post $copy, Post $original): void
    {
        $values = Values::raw($original);

        if ($values !== []) {
            Values::store($copy, $values);
        }

        if (ContentTypes::type($original->type)) {
            Taxonomies::sync($copy, Taxonomies::selected($original));
        }
    }

    private static function typeSelector(): Section
    {
        return Section::make(__('fields.type'))->schema([
            Select::make('type')
                ->label(__('fields.type'))
                ->hiddenLabel()
                ->options(fn () => ContentTypes::types()->map(fn ($t) => $t->name)->all())
                ->default(fn () => ContentTypes::type(request()->query('type'))?->slug ?? ContentTypes::types()->keys()->first())
                ->required()
                ->live()
                ->native(false)
                ->disabledOn('edit'),
        ]);
    }
}
