---
title: "Versions and deprecations"
description: "What stays stable in Qalam, how its version numbers work, how to declare the versions you support, and how features are deprecated and removed."
lang: en
dir: ltr
slug: versioning
order: 100
---

# Versions and deprecations

## What stays stable

These are the public surface of Qalam:

- The `plugin.json`, `settings.json` and `theme.json` fields described in [Building plugins](plugins.md) and [Building themes](themes.md).
- The `App\Plugins\Plugin` base class and the methods you override, and the `Hooks` class (`action`, `doAction`, `filter`, `applyFilters`).
- Every hook in the [hooks reference](hooks.md), with its name, arguments and their order.
- The Twig functions, filters and variables in the themes guide.
- The `qalam:` commands, their options and their `--json` output, in the [command-line reference](cli.md).
- The REST API under `/api/v1`, in the [API reference](api.md).
- The core service contracts in `App\Contracts` (below).

Anything else (internal classes, database tables, admin page classes, Blade views) can change in any release. Do not depend on it.

## Core service contracts

Plugins that need core services should type-hint these interfaces and resolve them from the container, not the classes behind them:

| Contract | What it does |
|---|---|
| `App\Contracts\ContentRepository` | Find published posts and pages, list them, their address and translations |
| `App\Contracts\MediaLibrary` | Find media, their addresses, and add a file to the library with the same type checks as an upload |
| `App\Contracts\SettingsStore` | Read and write settings (`group.key`) |
| `App\Contracts\Searcher` | Search the site with the active engine, and "did you mean" |
| `App\Contracts\PageCacheStore` | Drop one cached page or all of them |
| `App\Contracts\AdminNotifier` | The administrators' email addresses, and emailing them |

```php
use App\Contracts\ContentRepository;

public function boot(): void
{
    $latest = app(ContentRepository::class)->published(limit: 5);
}
```

Their methods and what they mean change only in a major release. A plugin may bind its own implementation (`app()->singleton(Searcher::class, MySearch::class)`) when it replaces a service.

## Code quality

Every file in `app/` declares `strict_types=1`. Before a change is committed:

- `composer lint` checks the code style with Pint (`composer format` fixes it);
- `composer analyse` runs Larastan at level 5. Existing findings are listed in `phpstan-baseline.neon`; new code must not add to it.

## Version numbers

Qalam follows [Semantic Versioning](https://semver.org): `MAJOR.MINOR.PATCH`.

- **Patch** (1.2.0 → 1.2.1) fixes problems. Nothing on the public surface is added, changed or removed.
- **Minor** (1.2 → 1.3) adds features and deprecates things. Nothing on the public surface is removed or breaks.
- **Major** (1 → 2) removes what was deprecated and may change the public surface. Every change is listed in the changelog with what to do instead.

A release can be tested first as a release candidate, such as `1.0.0-rc.1`. Candidates come before the release they lead to (`1.0.0-rc.2` < `1.0.0`), sites on a candidate get the next candidate and the release as updates, and `requires` treats a candidate as its release.

Plugins and themes use the same scheme for their own versions.

## Declaring the Qalam versions you support

Every plugin and theme sets `requires.qalam`:

```json
"requires": { "php": ">=8.3", "qalam": ">=1.0.0" }
```

- Use the **oldest Qalam version you tested** as the lower bound.
- Add an upper bound (`>=1.0.0 <2.0.0`) only when you know a newer release breaks your item. Without one, sites can keep using your item after they update Qalam.
- The syntax: `>=`, `<=`, `>`, `<`, `=`, `!=`, `^1.0` (same major), `~1.2.1` (tilde), `*`; separate parts with a space or comma (all must match) and alternatives with `||`.

Qalam uses this rule in three places: the Marketplace refuses to install an item that does not accept the site's version, Qalam refuses to activate one, and before a Qalam update the Updates page lists every active item that does not accept the new version.

## Deprecation policy

- A hook, field, function, command option or API field is **deprecated in a minor release and removed no earlier than the next major one**. For example: deprecated in 1.3, removed in 2.0 at the earliest.
- A deprecation is announced in the **Deprecated** section of `CHANGELOG.md`, with what to use instead and the earliest version that removes it.
- A deprecated item keeps working until it is removed.
- A security fix may change behaviour on the public surface in any release, when there is no safe way to keep the old behaviour. The changelog says so under **Security**.

Nothing is deprecated in Qalam 1.0.

## The changelog

`CHANGELOG.md` follows [Keep a Changelog](https://keepachangelog.com). Each release lists its changes under **Added**, **Changed**, **Deprecated**, **Removed**, **Fixed** and **Security**. Plugins and themes keep their own `CHANGELOG.md` in the same format.
