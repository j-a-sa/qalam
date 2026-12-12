---
title: "Building themes"
description: "Theme structure, template hierarchy, child themes, the Customizer, Twig functions, RTL and fonts."
lang: en
dir: ltr
slug: themes
order: 40
---

# Building themes

Themes are folders of [Twig](https://twig.symfony.com) templates. They run inside a **sandbox**: no PHP, no file access, no secrets. Every theme must work in both Arabic (RTL) and English (LTR).

## Start from a scaffold

```
php artisan qalam:make:theme my-theme
php artisan qalam:make:theme my-child --child-of=qalam-default
php artisan qalam:theme:activate my-theme
```

Without `--child-of`, `qalam:make:theme` copies the default theme into `themes/my-theme` with a new name and version, ready to change. With `--child-of`, it creates a child theme that only holds what you change: a `theme.json`, a stylesheet that loads the parent's, and a `single.twig` that extends the parent's.

## Structure

```
themes/my-theme/
├── theme.json
├── templates/
│   ├── layout.twig
│   ├── index.twig
│   ├── single.twig
│   ├── page.twig
│   ├── archive.twig
│   ├── search.twig
│   ├── 404.twig
│   └── partials/
├── assets/            # copied to public/themes/my-theme/ on activation
│   ├── style.css
│   └── fonts/<font-slug>/{regular,medium,bold}.woff2
└── lang/
    ├── ar.json
    └── en.json
```

PHP, `.phtml`, `.phar`, shell scripts and `.htaccess` files are rejected when a theme ZIP is uploaded.

## theme.json

```json
{
    "name": "My Theme",
    "slug": "my-theme",
    "version": "1.0.0",
    "author": "Your name",
    "description": "Short description",
    "parent": null,
    "supports": ["rtl", "ltr", "menus", "featured-image", "search", "pagination"],
    "credit_badge": "auto",
    "tokens": {
        "colors": { "primary": "#0F5C57", "accent": "#E3A23B", "background": "#fbfaf7", "text": "#1d1d1f", "footer_bg": "#0f1f20" },
        "fonts": { "body": "IBM Plex Sans Arabic", "heading": "IBM Plex Sans Arabic" },
        "layout": { "content_width": "720px" }
    },
    "customizer": {
        "colors": ["primary", "accent", "background", "text", "footer_bg"],
        "fonts": ["body", "heading"]
    }
}
```

- `tokens` become CSS variables: `--q-primary`, `--q-footer-bg`, `--q-font-body`, `--q-content-width`…
- `customizer` lists which tokens the site owner can change in **Appearance → Theme & customizer**. The site owner's choices override the token values and reach the theme as the same CSS variables, so use `var(--q-primary)` and friends in your CSS rather than fixed colours.
- `credit_badge`: `light` (white text, for dark footers), `dark` (dark text, for light footers) or `auto` (decided from `footer_bg`).
- `bundles` (optional): files joined and minified into one when the theme is published, for example `{"site.css": ["base.css", "blog.css"]}`.

## Template hierarchy

Qalam picks the first template that exists:

| Page | Templates tried |
|---|---|
| Home | `front-page` → `home` → `index` |
| Post | `single-{slug}` → `single` → `index` |
| Page | `page-{template}` → `page-{slug}` → `page` → `index` |
| Category | `category-{slug}` → `category` → `archive` → `index` |
| Tag | `tag-{slug}` → `tag` → `archive` → `index` |
| Search | `search` → `index` |
| Not found | `404` → `index` |

`{template}` is the value of the **Template** field on a page.

## Child themes

Set `"parent": "qalam-default"`. Any template missing in the child is loaded from the parent. To extend a parent template with the same name, use the `@parent` namespace:

```twig
{% extends '@parent/single.twig' %}
{% block content %}<div class="my-wrapper">{{ parent() }}</div>{% endblock %}
```

`asset('style.css')` looks in the child first, then in the parent. A child that ships its own `assets/style.css` replaces the parent's stylesheet, so start it with `@import url("../qalam-default/style.css");` to keep the parent's styles and add yours after it.

## Partials

`{{ partial('name') }}` prints `templates/partials/name.twig`. It looks in the active theme first, then in its parent, and passes the current variables. Add or change variables with a second argument: `{{ partial('post-card', {post: post}) }}`. Names use lowercase letters, digits, `-` and `_`, with `/` for subfolders.

The default theme is built from these partials: `head`, `header`, `brand`, `navigation`, `search-form`, `footer`, `footer-menu`, `post-list`, `post-card`, `pagination`, `empty-state`, `archive-header`, `search-header`, `search-filters`, `post-header`, `post-categories`, `post-meta`, `featured-image`, `post-content`, `post-tags`, `page-header`, `child-pages` and `not-found`.

To change one in a child theme, add a file with the same name, for example `templates/partials/post-meta.twig`. The rest still comes from the parent.

A plugin can replace any partial through the `theme.partial.{name}` filter, which receives the HTML, the name and the variables:

```php
Hooks::filter('theme.partial.header', fn (string $html, string $name, array $context) => view('my-plugin::header', ['site' => $context['site']])->render());
```

When a theme has no partial by that name, `partial()` prints nothing unless a plugin supplies the HTML through the filter. The partial's own output is escaped like any template. What a plugin returns is printed as it is.

## Variables

Available everywhere:

| Variable | Contents |
|---|---|
| `site` | `title`, `tagline`, `url`, `logo`, `locale`, `dir`, `default_locale` |
| `theme` | `slug`, `name`, `version`, `tokens` |
| `request` | `path`, `url`, `query` (search text) |
| `locale`, `dir` | Current language and direction of the page |
| `seo` | Data used by `qalam_head()` |
| `year` | Current year |

Per page: `post` (single), `page` and `children` (page), `posts` + `pagination` (lists), `archive` (category/tag), `search` (`query`, `total`, `filters`, `suggestion`; each post also has `snippet`, see [Search](search.md)), and the flags `is_home`, `is_single`, `is_page`, `is_archive`, `is_search`, `is_404`.

When **Settings → Reading** sets a page as the front page, `/` renders `front-page.twig` (falling back to the page's usual templates) with `is_front_page` set, and the chosen posts page renders `home.twig` with `is_posts_page` and that `page`.

A post contains: `title`, `url`, `excerpt` (the written excerpt, or the first 30 words), `summary` (the written excerpt only, empty when none), `content` (HTML — print with `|raw`), `locale`, `dir`, `published_at`, `reading_minutes`, `author.name`, `categories`, `tags`, and `featured_image` (`url`, `thumbnail`, `medium`, `large`, `alt`, `width`, `height`).

## Functions and filters

| Name | Use |
|---|---|
| `{{ qalam_head() }}` | **Required** in `<head>`: title, meta, Open Graph, favicon, fonts, CSS variables |
| `{{ qalam_credit() }}` | The "Powered by Qalam" badge. Place it in the footer; if a theme leaves it out it is added before `</body>` automatically. A theme cannot hide it; only the site owner can turn it off in Settings → General |
| `{{ hook('name') }}` | Output from plugins. Default points: `head`, `before_main`, `after_main`, `before_content`, `after_content`, `footer`, `body_end` |
| `{{ partial('name') }}` | A partial from `templates/partials/`, which a child theme or plugin can replace (see Partials above) |
| `menu('primary')` | Menu items: `label`, `url`, `target`, `active`, `children` |
| `setting('general.site_title')` | Public settings only (`general.*`, `appearance.*`, `seo.*`) |
| `asset('style.css')` | URL of a file in the theme's `assets/` (its minified copy when there is one) |
| `{{ stylesheet('style.css') }}` | The stylesheet `<link>`, preloaded; with `assets/critical.css` the critical rules are inlined and the full file loads after the content (see [Performance](performance.md#theme-files)) |
| `{{ image(post.featured_image, {size, sizes, class, priority}) }}` | A `<picture>` with AVIF or WebP, `srcset`, `sizes`, width and height, lazy loading, or `fetchpriority="high"` when `priority` is true. Qalam sets `picture{display:contents}`, so style the `img` as before. Pass `priority: true` only for the page's main image |
| `url('search')` | Absolute site URL |
| `<script nonce="{{ csp_nonce() }}">` | The page's Content Security Policy nonce. Put it on every inline `<script>`, or the script stops running when the site enforces the policy (see [Security](security.md#content-security-policy)) |
| `__('theme.read_more')` | Translation from the theme's `lang/*.json` or Qalam |
| `dir()`, `is_rtl()` | Direction helpers |
| `\|qalam_date` | Date in the site's calendar, format and numerals. `post.published_at\|qalam_date(true)` includes the time |
| `\|qalam_time` | Time only |
| `\|digits` | Converts digits to Arabic-Indic when the site uses them |
| `\|number(2)`, `\|currency('SAR')`, `\|percent`, `\|local_date('d MMMM y')` | Numbers, money, percentages and dates written the way the page language writes them (see [Languages](languages.md#numbers-money-and-dates)) |
| `\|excerpt(30)` | Plain-text excerpt of HTML |
| `{% apply region('header') %}…{% endapply %}` | Wrap the site header and footer in `layout.twig` (`region('header')`, `region('footer')`) so a plugin can replace them through the `theme.region.header` / `theme.region.footer` filters. Without such a plugin the output is unchanged |

Standard tags allowed: `if`, `for`, `set`, `block`, `extends`, `include`, `embed`, `macro`, `import`, `from`, `with`, `apply`, `verbatim`, `autoescape`, and `{% cache 'name' seconds %}…{% endcache %}`, which keeps a fragment for visitors until content changes (see [Performance](performance.md#fragments-in-themes)). Output is escaped automatically.

## RTL and LTR

- Use logical CSS properties: `margin-inline-start`, `padding-inline`, `inset-inline-end`, `border-inline-start`, `text-align: start`.
- Put `lang="{{ post.locale }}" dir="{{ post.dir }}"` on article elements so English posts read correctly on Arabic sites, and the reverse.
- Never hard-code left/right in layouts.

## Fonts

Qalam never loads fonts from outside services. Ship font files in `assets/fonts/<slug>/regular.woff2`, `medium.woff2`, `bold.woff2`, using these slugs: `ibm-plex-sans-arabic`, `tajawal`, `cairo`, `almarai`, `noto-kufi-arabic`, `readex-pro`. Qalam adds the `@font-face` rules automatically. Without files, the system font is used.

## Packaging and publishing

ZIP the theme folder (`my-theme/theme.json` at the top level) and upload it from **Appearance → Themes**, or run `php artisan qalam:theme:install path/to/my-theme.zip`. Uploading a newer version of an installed theme upgrades it, and `php artisan qalam:theme:rollback my-theme` goes back to the previous one.

To share it with every Qalam site, see [Publishing to the Marketplace](publishing.md).
