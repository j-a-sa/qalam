# Qalam · قلم

Arabic-first CMS for shared hosting (cPanel), by [Jumaat Alamal](https://j-a.sa) · [qalamcms.com](https://qalamcms.com).

Laravel 13 · Filament 5 · Twig (sandboxed themes) · PHP 8.3+ · MySQL / MariaDB.

Qalam is free software under the GNU GPL, version 2 or later, like WordPress. There is no license key, no registration and no activation: install it on any domain, or on your own computer, and every feature works. A small "Powered by Qalam" badge is on by default and can be turned off in Settings.

## Highlights

- Arabic and English everywhere: RTL/LTR admin and themes, per-user admin language, per-post language and direction, Arabic slugs, Arabic-aware search.
- Hijri (Umm al-Qura) and Gregorian dates, Arabic-Indic or Western numerals, one helper for themes and plugins (`qalam_date`).
- Posts, pages, categories, tags, scheduled publishing, revisions, media library with automatic sizes, TipTap editor, menus.
- Theme engine with template hierarchy, child themes, live customizer and a sandbox that keeps themes away from PHP and secrets.
- Plugin system with hooks, safe mode, settings forms, migrations, routes, admin pages, editor blocks and scheduled tasks.
- Full-page cache for visitors, served before the framework boots.
- Signed one-click updates with automatic backup and rollback.
- Qalam Market for plugins, themes and ready-made sites, with signed packages.

## What Qalam sends to our servers

Qalam talks to `api.qalamcms.com` only for update checks and Qalam Market. Each call carries an anonymous site number (a hash of a random install id), the Qalam version and, for the Market, the installed plugins and themes with their versions. It never sends your domain, your content or anything about your visitors.

Connecting a site to a Qalam Market account is optional (**Extensions → Connect to Qalam Market**). Only then does the Market learn the site's domain, so it can list the site in your account.

## Documentation

| Document | For |
|---|---|
| [docs/en/install.md](docs/en/install.md) | Installing on cPanel, Docker or your computer |
| [docker/README.md](docker/README.md) | Running Qalam in Docker |
| [docs/en/change-domain.md](docs/en/change-domain.md) | Moving a site to another domain |
| [docs/en/themes.md](docs/en/themes.md) | Building themes |
| [docs/en/plugins.md](docs/en/plugins.md) | Building plugins |
| [docs/en/index.md](docs/en/index.md) · [docs/ar/index.md](docs/ar/index.md) | All documentation in English and Arabic: API, hooks, command line, security, publishing |
| [docs/en/license.md](docs/en/license.md) · [docs/ar/license.md](docs/ar/license.md) | License, plugins and themes, the Qalam name |

## Development

```bash
composer install
php artisan serve
```

Open `/install`. SQLite is available in the installer for local testing.

```bash
php vendor/bin/pest
```

Point a development copy at another Market server with `QALAM_MARKET_API` in `.env` (default `https://api.qalamcms.com/api/v1`).

## Release

1. Bump `version` in `config/qalam.php`.
2. `php artisan filament:assets`
3. `php build/build.php` → `build/dist/qalam-<version>.zip` plus its SHA-256.
4. Publish the ZIP as a new release on the Qalam Market server. Sites accept an update only when its signature matches the release public key in `app/Releases/PublicKey.php`.

## Recovery

- `QALAM_SAFE_MODE=true` in `.env` pauses all plugins.
- Update backups are kept in `storage/app/qalam/updates/`.

## License

Copyright 2026 Jumaat Alamal (https://j-a.sa). Qalam is free software: you can redistribute it and/or modify it under the terms of the [GNU General Public License](LICENSE), version 2 or (at your option) any later version. It is distributed without any warranty.

Third-party libraries in `vendor/` and `public/` keep their own GPL-compatible licenses. The names "Qalam" and "قلم" and the Qalam logo are trademarks of Jumaat Alamal, and the GPL grants no right to use them; see [docs/en/license.md](docs/en/license.md).
