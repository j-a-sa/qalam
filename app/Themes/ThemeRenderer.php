<?php

declare(strict_types=1);

namespace App\Themes;

use App\Core\Content\CustomCode;
use App\Core\Settings\Settings;
use App\Core\Settings\SiteIdentity;
use App\Plugins\Hooks;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use Twig\Environment;

class ThemeRenderer
{
    private ?Theme $previewTheme = null;

    private ?array $previewTokens = null;

    public function __construct(
        private readonly ThemeManager $themes,
        private readonly TwigFactory $factory,
        private readonly CreditBadge $badge,
        private readonly Settings $settings,
    ) {}

    public function preview(Theme $theme, array $customizations): void
    {
        $this->previewTheme = $theme;
        $this->previewTokens = $this->themes->tokens($theme, $customizations);
    }

    public function theme(): Theme
    {
        return $this->previewTheme ?? $this->themes->active();
    }

    public function tokens(): array
    {
        return $this->previewTokens ?? $this->themes->tokens($this->theme());
    }

    public function resolve(Environment $twig, array $candidates): string
    {
        foreach ($candidates as $candidate) {
            if (! is_string($candidate) || $candidate === '' || ! preg_match('/^(@[a-z0-9][a-z0-9\-]*\/)?[\p{L}\p{N}\-_]+(\/[\p{L}\p{N}\-_]+)*$/u', $candidate)) {
                continue;
            }

            if ($twig->getLoader()->exists($candidate.'.twig')) {
                return $candidate.'.twig';
            }
        }

        return 'index.twig';
    }

    /**
     * One broken theme must not take the whole site down: when rendering fails, the error is
     * reported and the page is rendered again with the bundled default theme. If that fails
     * too (or the default theme itself was the one failing), the error is rethrown.
     */
    public function render(array $candidates, array $context = [], int $status = 200): Response
    {
        $theme = $this->theme();

        try {
            return $this->renderWith($theme, $this->tokens(), $candidates, $context, $status);
        } catch (HttpResponseException|HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            $fallback = $theme->slug === ThemeManager::DEFAULT ? null : $this->themes->find(ThemeManager::DEFAULT);

            if (! $fallback) {
                throw $e;
            }

            report($e);

            return $this->renderWith($fallback, $this->themes->tokens($fallback), $candidates, $context, $status);
        }
    }

    private function renderWith(Theme $theme, array $tokens, array $candidates, array $context, int $status): Response
    {
        $translator = app('translator');

        foreach ($theme->langPaths() as $path) {
            if (! in_array($path, $translator->getLoader()->jsonPaths(), true)) {
                Lang::addJsonPath($path);
                $translator->setLoaded([]);
            }
        }

        $twig = $this->factory->make($theme, $tokens);
        $template = $this->resolve($twig, $candidates);

        $context = Hooks::applyTypedFilters('array', 'theme.context', array_merge($this->globals($theme, $tokens), $context), $template);
        $html = $twig->render($template, $context);
        $html = $this->postProcess($html, $theme, $tokens);

        return new Response($html, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function globals(Theme $theme, array $tokens): array
    {
        $locale = app()->getLocale();
        $identity = SiteIdentity::get($locale);
        $upload = fn (mixed $path) => is_string($path) && $path !== '' ? Storage::disk('uploads')->url($path) : null;

        return [
            'site' => [
                'title' => $identity['title'],
                'tagline' => $identity['tagline'],
                'description' => $identity['description'],
                'footer' => $identity['footer'],
                'url' => ViewData::link('/'),
                'logo' => $upload($this->settings->get('general.logo')),
                // For dark backgrounds such as the footer; themes fall back to `logo` when null.
                'logo_light' => $upload($this->settings->get('general.logo_light')),
                'locale' => $locale,
                'dir' => qalam_dir($locale),
                'default_locale' => $this->settings->get('general.default_locale', config('app.locale')),
            ],
            'theme' => [
                'slug' => $theme->slug,
                'name' => $theme->name(),
                'version' => $theme->version(),
                'tokens' => $tokens,
            ],
            'request' => [
                'path' => '/'.ltrim(request()->path(), '/'),
                'url' => url()->current(),
                'query' => qalam_query_string('q'),
            ],
            'locale' => $locale,
            'dir' => qalam_dir($locale),
            'year' => now()->year,
        ];
    }

    private function postProcess(string $html, Theme $theme, array $tokens): string
    {
        $html = CustomCode::inject($html);
        $inject = '';

        if ($this->badge->enabled() && ! $this->badge->present($html)) {
            $inject .= $this->badge->wrapped($theme->creditBadge(), $tokens['colors']['footer_bg'] ?? null);
        }

        if ($inject !== '') {
            $position = strripos($html, '</body>');
            $html = $position === false ? $html.$inject : substr_replace($html, $inject, $position, 0);
        }

        return (string) Hooks::applyTypedFilters('string', 'theme.html', $html);
    }
}
