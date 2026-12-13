<?php

declare(strict_types=1);

namespace App\Themes;

final class Theme
{
    public function __construct(
        public readonly string $slug,
        public readonly string $path,
        public readonly array $manifest,
        public readonly ?Theme $parent = null,
    ) {}

    public function name(?string $locale = null): string
    {
        $name = $this->text('name', $locale);

        return $name !== '' ? $name : $this->slug;
    }

    /** A manifest text that is either plain or per language ({"ar": ..., "en": ...}), in the admin's language. */
    public function text(string $key, ?string $locale = null): string
    {
        $value = $this->manifest[$key] ?? '';

        if (is_array($value)) {
            $locale ??= app()->getLocale();
            $value = $value[$locale] ?? $value['en'] ?? $value['ar'] ?? reset($value);
        }

        return is_string($value) ? $value : '';
    }

    public function version(): string
    {
        return (string) ($this->manifest['version'] ?? '0.0.0');
    }

    public function supports(string $feature): bool
    {
        return in_array($feature, $this->manifest['supports'] ?? $this->parent?->manifest['supports'] ?? [], true);
    }

    public function creditBadge(): string
    {
        $value = $this->manifest['credit_badge'] ?? $this->parent?->creditBadge() ?? 'auto';

        return in_array($value, ['light', 'dark', 'auto'], true) ? $value : 'auto';
    }

    public function tokens(): array
    {
        // A malformed theme.json ("tokens": "…") must not break every page.
        $own = $this->manifest['tokens'] ?? [];
        $tokens = array_replace_recursive($this->parent?->tokens() ?? [], is_array($own) ? $own : []);

        // Themes that support dark mode get an on/off switch for it (templates: theme.tokens.options.dark_mode).
        if ($this->supports('dark-mode') && ! isset($tokens['options']['dark_mode'])) {
            $tokens['options'] = (is_array($tokens['options'] ?? null) ? $tokens['options'] : []) + ['dark_mode' => true];
        }

        return $tokens;
    }

    public function customizer(): array
    {
        $own = $this->manifest['customizer'] ?? null;

        return is_array($own) ? $own : ($this->parent?->customizer() ?? ['colors' => [], 'fonts' => []]);
    }

    /**
     * Theme options editable in the customizer, from `customizer.options` in theme.json. Only keys
     * that have a default in `tokens.options` count. Either a list of keys (boolean defaults become
     * a toggle) or a map: {"key": {"type": "toggle"|"select", "label": {"ar": "…", "en": "…"},
     * "choices": {"value": {"ar": "…", "en": "…"}}}}.
     *
     * @return array<string, array{type: string, label: mixed, choices: array<string, mixed>}>
     */
    public function customizerOptions(): array
    {
        $defaults = $this->tokens()['options'] ?? [];
        $declared = $this->customizer()['options'] ?? [];
        $options = [];

        if (! is_array($defaults) || ! is_array($declared)) {
            $declared = [];
        }

        foreach ($declared as $key => $definition) {
            if (is_int($key) && is_string($definition)) {
                [$key, $definition] = [$definition, []];
            }

            if (! is_string($key) || ! array_key_exists($key, $defaults) || ! is_array($definition)) {
                continue;
            }

            $choices = is_array($definition['choices'] ?? null) ? $definition['choices'] : [];
            $type = $definition['type'] ?? (is_bool($defaults[$key]) ? 'toggle' : ($choices ? 'select' : null));

            if ($type === 'toggle' || ($type === 'select' && $choices !== [])) {
                $options[$key] = ['type' => $type, 'label' => $definition['label'] ?? null, 'choices' => $choices];
            }
        }

        if ($this->supports('dark-mode') && ! isset($options['dark_mode'])) {
            $options['dark_mode'] = ['type' => 'toggle', 'label' => ['ar' => __('themes.dark_mode', [], 'ar'), 'en' => __('themes.dark_mode', [], 'en')], 'choices' => []];
        }

        return $options;
    }

    /** True when templates/index.twig exists here or in a parent: the template every page falls back to. */
    public function hasIndexTemplate(): bool
    {
        foreach ($this->templatePaths() as $path) {
            if (is_file($path.'/index.twig')) {
                return true;
            }
        }

        return false;
    }

    public function templatePaths(): array
    {
        return array_values(array_filter([
            is_dir($this->path.'/templates') ? $this->path.'/templates' : null,
            ...($this->parent?->templatePaths() ?? []),
        ]));
    }

    /**
     * Page templates the editor can pick: every templates/page-{name}.twig in this theme or its parent.
     * Labels come from theme.json "page_templates" ({"full": {"ar": "…", "en": "…"}}), then from
     * core translations for common names, then the name itself.
     */
    public function pageTemplates(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $templates = [];

        foreach (array_reverse($this->chain()) as $theme) {
            foreach (glob($theme->path.'/templates/page-*.twig') ?: [] as $file) {
                $name = substr(basename($file, '.twig'), 5);

                if ($name === '' || ! preg_match('/^[a-z0-9][a-z0-9\-_]*$/', $name)) {
                    continue;
                }

                $label = $theme->manifest['page_templates'][$name] ?? null;
                $label = is_array($label) ? ($label[$locale] ?? reset($label)) : $label;
                $templates[$name] = is_string($label) && $label !== ''
                    ? $label
                    : (trans()->has('content.page_templates.'.$name, $locale) ? __('content.page_templates.'.$name, [], $locale) : $name);
            }
        }

        ksort($templates);

        return $templates;
    }

    public function langPaths(): array
    {
        return array_values(array_filter([
            ...($this->parent?->langPaths() ?? []),
            is_dir($this->path.'/lang') ? $this->path.'/lang' : null,
        ]));
    }

    public function chain(): array
    {
        return [$this, ...($this->parent?->chain() ?? [])];
    }
}
