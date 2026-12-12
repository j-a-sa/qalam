---
title: "Qalam documentation"
description: "Install Qalam, build plugins and themes, and use its API, hooks and command line."
lang: en
dir: ltr
slug: index
order: 0
---

# Qalam documentation

Qalam is an Arabic-first content management system built on Laravel. It runs on ordinary cPanel hosting and in Docker, in Arabic and English.

## Run a site

| Page | What it covers |
|---|---|
| [Qalam 1.0 features](features.md) | Everything Qalam does, and the plugins and themes in Qalam Market |
| [Quick start](quick-start.md) | From nothing to a working site, and your first plugin, in a few minutes |
| [Installing Qalam](install.md) | cPanel shared hosting, Docker, and your own computer |
| [Changing the site domain](change-domain.md) | Moving a site to a new address |
| [Moving content and working independently](moving.md) | Export and import, moving from WordPress, ZIP packages, extra market sources, working offline |
| [Updates, health and backups](operations.md) | The check after updates and automatic rollback, `/qalam-health`, the update window, scheduled backups |
| [Languages](languages.md) | Site details per language, linked categories and tags, hreflang, numbers, money and dates |
| [License](license.md) | The GPL, plugins and themes, the badge and the Qalam name |

## Build for Qalam

| Page | What it covers |
|---|---|
| [Building plugins](plugins.md) | Structure, lifecycle, hooks, settings, migrations, blocks, scheduled tasks, testing, debugging |
| [Building themes](themes.md) | Template hierarchy, child themes, the Customizer, Twig functions, RTL, fonts |
| [Content types and custom fields](content-types.md) | Registering types, field groups, Hijri dates, field values in Twig and the API, permalinks |
| [Search](search.md) | Engines, Arabic normalization and stemming, ranking, filters, rebuilding the index |
| [Performance and caching](performance.md) | Page and object caches, fragments, AVIF and WebP images, theme bundles, preloads, benchmarks |
| [Security for developers](security.md) | Rules every plugin and theme must follow |
| [Publishing to the Marketplace](publishing.md) | Review, signing, updates, withdrawals and reports |
| [Versions and deprecations](versioning.md) | What stays stable, SemVer, and how things are retired |

## Reference

| Page | What it covers |
|---|---|
| [Hooks reference](hooks.md) | Every action and filter, generated from the code |
| [Command-line reference](cli.md) | Every `qalam:` Artisan command, generated from the code |
| [REST API](api.md) | Endpoints, tokens, errors, webhooks and headless mode |

The hooks and command-line references are generated with `php artisan qalam:docs:build`. Each page exists in Arabic in `docs/ar` under the same name.
