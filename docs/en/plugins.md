---
title: "Building plugins"
description: "Structure, lifecycle, hooks, settings, migrations, blocks, scheduled tasks, testing and debugging of Qalam plugins."
lang: en
dir: ltr
slug: plugins
order: 30
---

# Building plugins

Plugins add features without touching core files. They are PHP packages loaded only when active, isolated by **safe mode**: if a plugin throws during startup or inside a hook, or causes a fatal error, it is disabled automatically and the site keeps running.

## Start from a scaffold

```
php artisan qalam:make:plugin my-plugin --name="My Plugin"
php artisan qalam:plugin:activate my-plugin
vendor/bin/pest plugins/my-plugin/tests
```

`qalam:make:plugin` creates a working plugin with a manifest, a sample filter and action, a public route, a migration and model, a settings page, Arabic and English translations, a scheduled task, a Pest test, a README and a CHANGELOG. The bundled **Hello Qalam** plugin (`plugins/hello-qalam`) shows the remaining features: admin pages, editor blocks and theme partials.

## Structure

```
plugins/my-plugin/
├── plugin.json
├── settings.json            # optional: generates the settings screen
├── routes.php               # optional: public routes
├── api.php                  # optional: REST endpoints under /api/v1/plugins/my-plugin
├── src/
│   └── Plugin.php
├── database/migrations/     # optional
├── resources/views/         # optional: Blade views for admin pages (namespace my-plugin::)
├── templates/               # optional: Twig partials and pages for themes (namespace @my-plugin/)
├── lang/{ar,en}/*.php       # optional: __('my-plugin::file.key') or $this->trans('file.key')
├── tests/                   # optional: Pest tests
└── CHANGELOG.md
```

## plugin.json

```json
{
    "name": { "ar": "إضافتي", "en": "My Plugin" },
    "slug": "my-plugin",
    "version": "1.0.0",
    "description": { "ar": "…", "en": "…" },
    "author": "Your name",
    "class": "MyPlugin\\Plugin",
    "namespace": "MyPlugin\\",
    "permissions": ["db", "admin-pages"],
    "requires": {
        "php": ">=8.3",
        "qalam": ">=1.0.0",
        "plugins": []
    }
}
```

- The folder name is the slug: lowercase letters, numbers and dashes.
- `src/` is autoloaded with PSR-4 under `namespace`.
- `requires.qalam` is the oldest Qalam version you tested. See [Versions and deprecations](versioning.md).
- `requires.plugins` lists slugs that must be active first. Qalam refuses to deactivate or remove a plugin while another active plugin needs it.
- `permissions` lists what the plugin uses: `db`, `http-outbound`, `filesystem`, `mail`, `api-routes`, `admin-pages` and `cron`. Qalam shows it before an install or update and notes uses that were not declared. See [Security](security.md#permissions-your-plugin-declares).

## Lifecycle

| Step | What runs |
|---|---|
| Install (upload, Marketplace or `qalam:plugin:install`) | Files are unpacked into `plugins/{slug}`. Nothing runs yet. |
| Activate | Migrations run, then `activate()`, then `register()` and `boot()`. Fires `plugin.activated`. |
| Every request while active | `register()` (add hooks here), then `boot()`, then `qalam.booted` once all plugins are up. |
| Upgrade (newer version uploaded) | New migrations run and `activate()` runs again with the new code, on the next request. |
| Deactivate | `deactivate()`, then its hooks are removed. Fires `plugin.deactivated`. Tables and settings stay. |
| Remove (`qalam:plugin:remove`) | `uninstall()`, then its migrations are rolled back and its folder deleted. |
| Roll back (`qalam:plugin:rollback`) | The previous version's files come back. Data the newer version changed stays as it is. |

```php
namespace MyPlugin;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;

class Plugin extends BasePlugin
{
    public function register(): void {}
    public function boot(): void {}
    public function activate(): void {}
    public function deactivate(): void {}
    public function uninstall(): void {}

    public function schedule(Schedule $schedule): void {}
    public function adminPages(): array { return []; }
    public function adminResources(): array { return []; }
    public function editorBlocks(): array { return []; }
    public function partials(): array { return []; }
}
```

Helpers: `$this->setting('key', $default)`, `$this->trans('messages.key')`, `$this->path('src')`, `$this->slug()`.

## Hooks

```php
Hooks::action('post.published', fn (Post $post) => …, priority: 10);
Hooks::doAction('my-plugin.something', $data);

Hooks::filter('post.content', fn (string $html, Post $post) => $html.'…', priority: 10);
$value = Hooks::applyFilters('my-plugin.value', $value, $extra);
```

Lower priority runs first; equal priorities run in registration order. Name the hooks your plugin fires `{slug}.{event}`.

If your plugin turns a placeholder in content into HTML (a form, a gallery, a signup box), register it on `content.blocks`, not `post.content`:

```php
Hooks::filter('content.blocks', fn (string $html) => str_contains($html, 'data-my-block') ? $this->expand($html) : $html);
```

`content.blocks` has no post. It runs inside `post.content` at priority 15, after access checks, and also on site headers and footers built from saved sections, so your block works there too. Keep `post.content` for work that depends on the post, such as ads or members-only checks.

The [hooks reference](hooks.md) lists every core hook with its arguments, return value, the version it appeared in and an example. On a site, `php artisan qalam:hooks:list` shows the same list plus the hooks active plugins fire, and how many listeners each has.

Hooks are named `domain.entity.event`: `content.post.created`, `display.post.title`, `query.archive.posts`, `admin.posts.columns`, `user.session.login`. Older names such as `post.saved` still work. To add a content type from a plugin, see [Content types and custom fields](content-types.md).

Theme points available to `hook()`: `head`, `header`, `before_main`, `after_main`, `before_content`, `after_content`, `footer`, `body_end`. Build frontend links with `ViewData::link('/path', $locale)` so URL filters apply.

`frontend.response` runs before a page is stored in the page cache, so changes you make to the HTML are cached with it. Cached pages are served before Qalam starts, so a plugin that must see every request (maintenance mode, A/B tests) should flush the page cache when it switches on and return `false` from `page_cache.store` while it is active.

## Settings screen

`settings.json` generates a form, opened with the **Settings** button next to the active plugin in **System → Extensions → Plugins**:

```json
{
    "fields": [
        { "key": "greeting", "type": "text", "label": { "ar": "التحية", "en": "Greeting" }, "default": "Hello", "required": true },
        { "key": "enabled", "type": "toggle", "label": "Enabled", "default": true },
        { "key": "color", "type": "color", "label": "Colour", "default": "#E3A23B" },
        { "key": "size", "type": "select", "label": "Size", "options": { "s": "Small", "l": "Large" }, "default": "s" }
    ]
}
```

Types: `text`, `textarea`, `toggle`, `select`, `number`, `color`, `email`, `url`, `password`. Optional `help` and `required`. In `help`, `{site_url}` becomes the site address and `{value}` the field's current value. Values are read with `$this->setting('greeting')`. `password` fields are stored encrypted, and `setting()` returns them decrypted.

A long form can be grouped under headings: add `"sections": { "sending": { "label": { "ar": "الإرسال", "en": "Sending" } } }` next to `fields`, and `"section": "sending"` on each field that belongs there. Fields without a section come first.

A plugin that uses the site's Anthropic key (`App\Core\Ai\Connection`) says so in `register()` with `Hooks::filter('ai.in_use', fn () => true);`. Settings → AI is shown while any active plugin does this, or while a key is already stored.

## Routes

`routes.php` is loaded with the `web` middleware group:

```php
Route::get('/my-plugin/feed', fn () => response()->json([...]))->name('my-plugin.feed');
```

Plugin routes take priority over Qalam's page URLs.

`api.php` is loaded with the API middleware under `/api/v1/plugins/{slug}`, and route names get the prefix `api.plugins.{slug}.`. Protect write endpoints with `->middleware(['auth:sanctum', 'ability:content:write'])`. See the [API reference](api.md).

## Database

Put normal Laravel migrations in `database/migrations/`. They run on activation and when Qalam or the plugin updates, and are rolled back on removal. Prefix table names with your slug. Use the schema builder or Eloquent, never SQL built from user input.

## Admin pages

Return Filament page or resource classes from `adminPages()` / `adminResources()`. Use `protected string $view = 'my-plugin::page';` for Blade views from `resources/views`. Check permissions in `canAccess()`.

## Editor blocks

Return classes extending `Filament\Forms\Components\RichEditor\RichContentCustomBlock` from `editorBlocks()`. The same classes render the block on the site. Escape all user input in `toHtml()`.

## Theme partials and pages

```php
public function partials(): array
{
    return ['footer' => 'banner.twig'];
}
```

`templates/banner.twig` is rendered wherever the theme calls `{{ hook('footer') }}`, inside the same Twig sandbox. Pass data to it through the `theme.context` filter.

To render a full page from your plugin inside the active theme:

```php
use App\Http\Controllers\FrontendController;
use App\Themes\ThemeRenderer;

FrontendController::bootLocale();

return app(ThemeRenderer::class)->render(['@my-plugin/page'], ['seo' => ['title' => 'My page'], 'items' => $items]);
```

`templates/page.twig` can `{% extends 'layout.twig' %}` and fill `{% block content %}`. Pass plain arrays: theme templates cannot call methods on objects. For a single post of your own type, `FrontendController::seoFor($post)` builds the same SEO array core uses.

## Scheduled tasks

```php
public function schedule(Schedule $schedule): void
{
    $schedule->call(fn () => …)->daily()->name('my-plugin:cleanup')->withoutOverlapping();
}
```

These run from Qalam's single cron job (or the Docker container's scheduler). Always give the task a `name()`.

## Testing

Plugin tests use Pest and Qalam's test case:

```php
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(fn () => expect(app(PluginManager::class)->activate('my-plugin'))->toBe([]));

it('adds the notice', function () {
    // …
});
```

Run them from the Qalam folder with `vendor/bin/pest plugins/my-plugin/tests`.

## Errors and debugging

- An exception in `register()` or `boot()` turns the plugin off. A fatal error is caught on the next request and does the same. An exception in `activate()` stops the activation. The Plugins page shows the message with the file and line inside your plugin, for example `src/Plugin.php · line 42`.
- An exception inside a hook listener is recorded against the plugin, which stays active; the Plugins page shows it in amber. Most filters keep their previous value; some fail closed (see the [hooks reference](hooks.md)).
- `php artisan qalam:doctor` lists failed and degraded plugins with the same file and line, and advice.
- `QALAM_SAFE_MODE=true` in `.env` pauses every plugin, to reach the dashboard after a plugin broke the site.
- **Hook debugging** shows administrators a panel at the bottom of every page and dashboard screen: each hook that ran, how many times, how many listeners it had, and the time spent per plugin. Turn it on in **System → Maintenance & Tools → System info**, or with `QALAM_HOOK_DEBUG=true`. It slows pages a little, so turn it off when you are done.

## Packaging and publishing

ZIP the plugin folder (`my-plugin/plugin.json` at the top level) and upload it in **System → Extensions → Plugins → Upload plugin (ZIP)** (administrators only), or run `php artisan qalam:plugin:install path/to/my-plugin.zip`. Uploading a newer version upgrades it and re-runs migrations if it is active. Packages are limited to 60 MB unpacked; paths outside the folder and symbolic links are rejected.

To share it with every Qalam site, see [Publishing to the Marketplace](publishing.md). Before publishing, read [Security for developers](security.md).
