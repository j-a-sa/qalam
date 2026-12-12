<?php

namespace QalamSeo;

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\ViewColumn;
use Illuminate\Http\Request;
use QalamSeo\Analysis\AnalysisPanel;
use QalamSeo\Analysis\PostAnalysis;
use QalamSeo\Filament\Resources\NotFound\NotFoundResource;
use QalamSeo\Filament\Resources\Redirects\RedirectResource;
use QalamSeo\Models\NotFound;
use QalamSeo\Models\PostSeo;
use QalamSeo\Models\Redirect;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class Plugin extends BasePlugin
{
    public const IGNORED_404 = '/(\.(php|asp|aspx|jsp|cgi|env|git|sql|bak|zip|ini|log)$)|(^\/?(wp-|xmlrpc|\.well-known|cgi-bin|vendor|phpmyadmin|admin\/|livewire\/|filament\/))/i';

    public function register(): void
    {
        Hooks::filter('head.tags', fn (string $tags, array $seo = []) => $tags.$this->headTags($seo), 30);
        Hooks::filter('frontend.intercept', fn ($response, Request $request) => $response ?? $this->redirectFor($request), 5);
        Hooks::filter('frontend.not_found', fn ($response, Request $request) => $response ?? $this->redirectFor($request), 5);
        Hooks::action('frontend.404', fn (Request $request) => $this->log404($request));
        Hooks::action('post.saved', fn ($post) => AutoRedirects::record($post));
        Hooks::action('post.saved', fn (Post $post) => $this->refreshAnalysis($post));
        Hooks::filter('admin.post_form.side', fn (array $components) => [...$components, $this->analysisSection()]);
        Hooks::filter('admin.post_table.columns', fn (array $columns) => [...$columns, $this->analysisColumn()]);
        Post::resolveRelationUsing('qalamSeo', fn (Post $post) => $post->hasOne(PostSeo::class, 'post_id'));
        Hooks::action('post.deleted', fn ($post) => $post->status === Post::PUBLISHED ? AutoRedirects::forget($post) : null);
        Hooks::action('url.moved', fn (string $from, string $to) => AutoRedirects::moved($from, $to));
        Hooks::action('url.arrived', fn (string $url) => AutoRedirects::arrived($url));
        Hooks::action('url.gone', fn (string $url) => AutoRedirects::gone($url));
        (new \QalamSeo\Ai\Visibility($this))->register();
        Hooks::filter('sitemap.urls', fn (array $urls) => $this->setting('noindex_tags', false)
            ? array_values(array_filter($urls, fn ($url) => ! is_array($url) || ! self::isTagArchive((string) parse_url((string) ($url['loc'] ?? ''), PHP_URL_PATH))))
            : $urls);
        Hooks::filter('admin.hubs', fn (array $hubs) => $hubs + ['seo' => [
            'label' => __('qalam-seo::messages.group'),
            'icon' => 'heroicon-o-magnifying-glass',
            'group' => __('admin.nav.site'),
            'sort' => 40,
            'items' => [
                ['plugin' => 'qalam-seo', 'label' => __('admin.hubs.settings')],
                ['page' => RedirectResource::class],
                ['page' => NotFoundResource::class],
            ],
        ]]);
    }

    public function adminResources(): array
    {
        return [RedirectResource::class, NotFoundResource::class];
    }

    public function analysisSection(): Section
    {
        return Section::make(__('qalam-seo::analysis.section'))
            ->collapsible()
            ->collapsed(fn (string $operation) => $operation === 'create')
            ->schema([
                TextInput::make(AnalysisPanel::KEYPHRASE)
                    ->label(__('qalam-seo::analysis.focus_keyphrase'))
                    ->helperText(__('qalam-seo::analysis.focus_keyphrase_help'))
                    ->maxLength(191)
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (TextInput $component, ?Post $record) => $record ? $component->state(PostAnalysis::keyphrase($record)) : null)
                    ->saveRelationshipsUsing(fn (Post $record, ?string $state) => PostAnalysis::store($record, $state)),
                AnalysisPanel::make(),
            ]);
    }

    public function analysisColumn(): ViewColumn
    {
        return ViewColumn::make('qalamSeo.seo_score')
            ->label(__('qalam-seo::analysis.column'))
            ->view('qalam-seo::score-column')
            ->toggleable()
            ->visibleFrom('md');
    }

    public function refreshAnalysis(Post $post): void
    {
        try {
            PostAnalysis::refresh($post);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function headTags(array $seo): string
    {
        $tags = [];

        foreach (['google' => 'google-site-verification', 'bing' => 'msvalidate.01', 'yandex' => 'yandex-verification'] as $key => $name) {
            $code = trim((string) $this->setting($key.'_verification'));

            if ($code !== '') {
                $tags[] = '<meta name="'.$name.'" content="'.e($code).'">';
            }
        }

        $handle = trim((string) $this->setting('twitter_site'));

        if ($handle !== '') {
            $tags[] = '<meta name="twitter:site" content="'.e(str_starts_with($handle, '@') ? $handle : '@'.$handle).'">';
        }

        if ($this->setting('noindex_tags', false) && self::isTagArchive(request()->path())) {
            $tags[] = '<meta name="robots" content="noindex, follow">';
        }

        try {
            $graph = (new Schema($this, app(Settings::class)))->graph($seo);
            $tags[] = '<script type="application/ld+json">'.json_encode($graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP).'</script>';
        } catch (Throwable $e) {
            report($e);
        }

        return implode("\n", $tags)."\n";
    }

    /** tag/x, or a language-prefixed en/tag/x. */
    public static function isTagArchive(string $path): bool
    {
        $segments = explode('/', trim($path, '/'));

        if (count($segments) > 2 && array_key_exists($segments[0], (array) config('qalam.locales'))) {
            array_shift($segments);
        }

        return count($segments) >= 2 && $segments[0] === 'tag' && $segments[1] !== '';
    }

    public function redirectFor(Request $request): ?Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return null;
        }

        $rule = Redirect::match('/'.$request->path());

        if (! $rule) {
            return null;
        }

        Redirect::query()->whereKey($rule['id'])->update(['hits' => \DB::raw('hits + 1'), 'last_hit_at' => now()]);

        if ((int) $rule['status'] === 410) {
            return new Response('', 410);
        }

        $to = (string) $rule['to'];

        if ($to === '') {
            return null;
        }

        $target = str_starts_with($to, 'http://') || str_starts_with($to, 'https://') ? $to : url('/'.ltrim($to, '/'));

        // Rules saved before loop validation existed: never redirect a URL to itself or back into the same rule.
        if (Redirect::loops((string) $rule['from'], (string) $rule['to'])
            || (mb_strtolower((string) parse_url($target, PHP_URL_HOST)) === mb_strtolower($request->getHost())
                && Redirect::normalize((string) parse_url($target, PHP_URL_PATH)) === Redirect::normalize('/'.$request->path()))) {
            return null;
        }

        $query = $request->getQueryString();

        return new RedirectResponse($target.($query && ! str_contains($target, '?') ? '?'.$query : ''), in_array((int) $rule['status'], [301, 302, 307, 308], true) ? (int) $rule['status'] : 301);
    }

    public function log404(Request $request): void
    {
        if (! $this->setting('log_404', true)) {
            return;
        }

        $path = Redirect::normalize('/'.$request->path());

        if (preg_match(self::IGNORED_404, $path) || mb_strlen($path) > 500) {
            return;
        }

        $referrer = mb_substr((string) $request->headers->get('referer'), 0, 500) ?: null;
        $updated = NotFound::query()->where('path', $path)->update([
            'hits' => \DB::raw('hits + 1'),
            'last_seen_at' => now(),
            'referrer' => $referrer ?? \DB::raw('referrer'),
        ]);

        if ($updated === 0) {
            if (NotFound::query()->count() >= NotFound::LIMIT) {
                NotFound::query()->orderBy('last_seen_at')->orderBy('hits')->limit(50)->get()->each->delete();
            }

            NotFound::query()->create(['path' => $path, 'referrer' => $referrer, 'last_seen_at' => now()]);
        }
    }
}
