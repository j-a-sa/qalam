---
title: "Command-line reference"
description: "Every qalam: Artisan command and its options."
lang: en
dir: ltr
slug: cli
order: 70
generated: true
---

# Command-line reference

Run the commands from the site folder with php artisan. Commands accept --json (a JSON result for scripts: ok, message, data) and --lang=ar or --lang=en for the language of their messages, unless their section says otherwise. A command exits with 0 on success and 1 on failure.

## `qalam:benchmark`

Measure response time, memory and queries of the main pages with and without caches

```
php artisan qalam:benchmark [--runs=] [--path=] [--compare=] [--no-save]
```

| Name | Kind | Details |
|---|---|---|
| `--runs=` | option | Measurements per page and mode (the median is kept) |
| `--path=` | option | Measure these addresses instead of the default pages |
| `--compare=` | option | A saved version to compare with (default: the newest other one) |
| `--no-save` | option | Do not save the results |

## `qalam:cache:flush`

Clear the page, application, view, route and config caches

```
php artisan qalam:cache:flush
```

## `qalam:cache:warm`

Visit every sitemap address so pages are cached before visitors arrive

```
php artisan qalam:cache:warm [--limit=]
```

| Name | Kind | Details |
|---|---|---|
| `--limit=` | option | The most addresses to visit |

## `qalam:change-domain`

Move the site to a new domain: update APP_URL, clear caches and rewrite stored links

This command does not accept --json or --lang.

```
php artisan qalam:change-domain <url> [--dry-run]
```

| Name | Kind | Details |
|---|---|---|
| `url` | required argument | The new site address, e.g. https://example.com |
| `--dry-run` | option | Show what would change without changing anything |

## `qalam:demo`

Fill the site with Arabic and English demo content, or reset the public demo

This command does not accept --json or --lang.

```
php artisan qalam:demo [--reset] [--rebuild] [--snapshot] [--kit=] [--market] [--switch-kit] [--force]
```

| Name | Kind | Details |
|---|---|---|
| `--reset` | option | Undo visitor changes: restore the demo snapshot if there is one, otherwise delete all content, media, menus and non-admin users and seed again |
| `--rebuild` | option | Delete all content and seed again with the default theme, ignoring any snapshot |
| `--snapshot` | option | Save the current site (database, plugins, themes, uploads) as the state --reset returns to |
| `--kit=` | option | After seeding, turn the site into a site kit from resources/kits (store, clinic…) |
| `--market` | option | Install a kit's missing plugins and theme from the market |
| `--switch-kit` | option | Public demo: if a visitor asked for a site kit, reset to the snapshot and apply it |
| `--force` | option | Run without confirmation |

## `qalam:docs:build`

Generate the hooks and command-line references in docs/

```
php artisan qalam:docs:build [--check]
```

| Name | Kind | Details |
|---|---|---|
| `--check` | option | Only report generated files that are out of date |

## `qalam:doctor`

Check the server, settings, scheduler, queue, cache, updates and plugins, with advice

```
php artisan qalam:doctor
```

## `qalam:export`

Export all content, users (without passwords), settings and media to a ZIP in the open Qalam format

```
php artisan qalam:export [--output=]
```

| Name | Kind | Details |
|---|---|---|
| `--output=` | option | Copy the ZIP to this path |

## `qalam:hooks:list`

List every hook with its arguments, where it is fired and how many listeners it has

```
php artisan qalam:hooks:list [--source=] [--search=]
```

| Name | Kind | Details |
|---|---|---|
| `--source=` | option | core, plugins, or a plugin slug |
| `--search=` | option | Only hooks whose name contains this text |

## `qalam:import`

Import a ZIP made by qalam:export (or Tools > Export) into this site, keeping what already exists

```
php artisan qalam:import <file> [--no-users] [--no-settings] [--user=]
```

| Name | Kind | Details |
|---|---|---|
| `file` | required argument | The export ZIP |
| `--no-users` | option | Do not create users that are not on this site |
| `--no-settings` | option | Keep this site's settings |
| `--user=` | option | Email of the author for content whose author is not imported |

## `qalam:install`

Install Qalam without the browser wizard (for hosting automation)

This command does not accept --json or --lang.

```
php artisan qalam:install [--db-driver=] [--db-host=] [--db-port=] [--db-name=] [--db-user=] [--db-password=] [--url=] [--title=] [--locale=] [--admin-name=] [--admin-email=] [--admin-password=]
```

| Name | Kind | Details |
|---|---|---|
| `--db-driver=` | option | mysql or sqlite |
| `--db-host=` | option |  |
| `--db-port=` | option |  |
| `--db-name=` | option | Database name (or the SQLite file name) |
| `--db-user=` | option |  |
| `--db-password=` | option | Prefer the QALAM_INSTALL_DB_PASSWORD environment variable |
| `--url=` | option | Full site address, for example https://example.com |
| `--title=` | option | Site name |
| `--locale=` | option | Default language |
| `--admin-name=` | option |  |
| `--admin-email=` | option |  |
| `--admin-password=` | option | Prefer the QALAM_INSTALL_ADMIN_PASSWORD environment variable |

## `qalam:integrity`

Compare core files with the release checksums and list changed, missing and unknown files

```
php artisan qalam:integrity
```

## `qalam:make:plugin`

Create a new plugin with a manifest, hooks, a route, a migration, a settings page, translations and a test

```
php artisan qalam:make:plugin <slug> [--name=] [--author=] [--force]
```

| Name | Kind | Details |
|---|---|---|
| `slug` | required argument | Lowercase letters, digits and dashes |
| `--name=` | option | Display name |
| `--author=` | option | Author name |
| `--force` | option | Replace an existing folder |

## `qalam:make:theme`

Create a new theme, either a full copy of the default theme or a child theme

```
php artisan qalam:make:theme <slug> [--child-of=] [--name=] [--author=] [--force]
```

| Name | Kind | Details |
|---|---|---|
| `slug` | required argument | Lowercase letters, digits and dashes |
| `--child-of=` | option | Make a child theme of this theme |
| `--name=` | option | Display name |
| `--author=` | option | Author name |
| `--force` | option | Replace an existing folder |

## `qalam:media:optimize`

Make the sizes and AVIF or WebP copies of uploaded images, in batches on the queue

```
php artisan qalam:media:optimize [--all] [--batch=]
```

| Name | Kind | Details |
|---|---|---|
| `--all` | option | Remake every image, not only those without a modern copy |
| `--batch=` | option | Images per batch |

## `qalam:optimize`

Cache config, routes, views and events, then reset OPcache; undone step by step if anything fails

```
php artisan qalam:optimize
```

## `qalam:plugin:activate`

Activate a plugin

```
php artisan qalam:plugin:activate <slug>
```

| Name | Kind | Details |
|---|---|---|
| `slug` | required argument |  |

## `qalam:plugin:deactivate`

Deactivate a plugin

```
php artisan qalam:plugin:deactivate <slug>
```

| Name | Kind | Details |
|---|---|---|
| `slug` | required argument |  |

## `qalam:plugin:install`

Install or upgrade a plugin from the market or a ZIP file

```
php artisan qalam:plugin:install <source> [--activate]
```

| Name | Kind | Details |
|---|---|---|
| `source` | required argument | A market slug or the path of a plugin ZIP file |
| `--activate` | option | Activate the plugin after installing it |

## `qalam:plugin:list`

List installed plugins

```
php artisan qalam:plugin:list [--status=]
```

| Name | Kind | Details |
|---|---|---|
| `--status=` | option | Only plugins with this status (active, inactive, installed, failed) |

## `qalam:plugin:remove`

Uninstall a plugin: roll back its tables and delete its files

```
php artisan qalam:plugin:remove <slug> [--force]
```

| Name | Kind | Details |
|---|---|---|
| `slug` | required argument |  |
| `--force` | option | Do not ask for confirmation |

## `qalam:plugin:rollback`

Go back to the version a plugin had before its last update

```
php artisan qalam:plugin:rollback <slug>
```

| Name | Kind | Details |
|---|---|---|
| `slug` | required argument |  |

## `qalam:plugin:update`

Update plugins from the Qalam Market

```
php artisan qalam:plugin:update [slug] [--all]
```

| Name | Kind | Details |
|---|---|---|
| `slug` | optional argument | The plugin to update |
| `--all` | option | Update every plugin with a newer market version |

## `qalam:publish-scheduled`

Publish scheduled posts whose time has come

This command does not accept --json or --lang.

```
php artisan qalam:publish-scheduled
```

## `qalam:search:reindex`

Rebuild the search index

```
php artisan qalam:search:reindex [--fresh]
```

| Name | Kind | Details |
|---|---|---|
| `--fresh` | option | Start over even if a rebuild is in progress |

## `qalam:theme:activate`

Make a theme the active theme

```
php artisan qalam:theme:activate <slug>
```

| Name | Kind | Details |
|---|---|---|
| `slug` | required argument |  |

## `qalam:theme:install`

Install or upgrade a theme from the market or a ZIP file

```
php artisan qalam:theme:install <source> [--activate]
```

| Name | Kind | Details |
|---|---|---|
| `source` | required argument | A market slug or the path of a theme ZIP file |
| `--activate` | option | Use the theme after installing it |

## `qalam:theme:list`

List installed themes

```
php artisan qalam:theme:list
```

## `qalam:theme:rollback`

Go back to the version a theme had before its last update

```
php artisan qalam:theme:rollback <slug>
```

| Name | Kind | Details |
|---|---|---|
| `slug` | required argument |  |

## `qalam:update:apply`

Download and install the newest Qalam release

```
php artisan qalam:update:apply [--finish] [--force]
```

| Name | Kind | Details |
|---|---|---|
| `--finish` | option | Only finish an update that was already downloaded |
| `--force` | option | Do not ask for confirmation |

## `qalam:update:check`

Check the Qalam Market for a newer Qalam release

```
php artisan qalam:update:check
```

## `qalam:user:create`

Create a user account

```
php artisan qalam:user:create <email> [--name=] [--role=] [--password=]
```

| Name | Kind | Details |
|---|---|---|
| `email` | required argument |  |
| `--name=` | option | Display name |
| `--role=` | option | Role name |
| `--password=` | option | Password (asked for when left out; generated with --no-interaction) |

## `qalam:user:reset-2fa`

Turn off two-factor sign-in for a user who lost their device

```
php artisan qalam:user:reset-2fa <email> [--force]
```

| Name | Kind | Details |
|---|---|---|
| `email` | required argument |  |
| `--force` | option | Do not ask for confirmation |

## `qalam:user:role`

Show or change the role of a user

```
php artisan qalam:user:role <email> [role]
```

| Name | Kind | Details |
|---|---|---|
| `email` | required argument |  |
| `role` | optional argument | The new role; leave out to show the current roles |
