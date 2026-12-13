# Changelog

All notable changes to Qalam are listed here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and Qalam uses [Semantic Versioning](https://semver.org/) as described in `docs/en/versioning.md`.

## [1.0.0-rc.3] - 2026-12-13

### Added

- The update check tells Qalam Market which installed plugins and themes are switched on, so the market's "Active sites" counts real use. It is sent only to Qalam Market.
- Themes can give their name as `{"ar": ..., "en": ...}`, shown in the admin's language. The default theme has an Arabic name.
- A new site gets a primary menu with a Home link.

### Changed

- The Docker image is published as `ghcr.io/j-a-sa/qalam`.
- The firewall's block page says a request looked like an attack, or that the address is blocked for an hour, instead of blaming the visitor's network.
- Error pages, including the admin 404, are styled, translated and right to left in Arabic.
- The installer mentions SQLite for local trials, asks for host, port and username only for MySQL, and names fields by their labels in its messages. On Windows its last page shows `php artisan schedule:work`.
- Arabic admin: the required mark and empty-list heading are translated, and fields with hidden labels have names for screen readers.
- User form: roles are picked with checkboxes, and the author page address reads left to right.
- The plugins page shows a progress banner while a change runs, and dashboard cards load with the page.

### Fixed

- The optimizer that runs after installing and after plugin changes has its own time limit and finishes when the visitor leaves, so PHP's 30-second limit can't stop it before its check and rollback.
- A fresh clone shows the admin panel with the default look before its Vite theme is built, instead of an error.
- Slugs no longer keep text from HTML tags or scripts.
- The browser tab title updates after a record is saved.
- The default theme's footer stays at the bottom of short pages.

## [1.0.0-rc.2] - 2026-12-12

### Changed

- Qalam is now free software under the GNU General Public License, version 2 or later, like WordPress. The license is in the `LICENSE` file and explained in [docs/en/license.md](docs/en/license.md).
- The "Powered by Qalam" badge is on by default and can be turned off in Settings → General. Turning it off also removes the generator tag and the `X-Powered-By: Qalam` header.

### Removed

- The terms of use and their acceptance step in the installer, and the `--accept-terms` option of `qalam:install`.

## [1.0.0-rc.1] - 2026-12-12

The first release candidate of Qalam 1.0. Everything Qalam does is listed in [docs/en/features.md](docs/en/features.md) ([Arabic](docs/ar/features.md)).
