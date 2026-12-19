# Changelog

All notable changes to Qalam are listed here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and Qalam uses [Semantic Versioning](https://semver.org/) as described in `docs/en/versioning.md`.

## [1.0.0-rc.5] - 2026-12-19

### Fixed

- The stated PHP requirement is now 8.4.1 in the installer check, Site Health, `composer.json` and the documentation. They said 8.3, but Qalam's bundled libraries need 8.4.1 and stop on anything older.
- New plugins made from the template ask for PHP 8.4, and the hooks reference lists the `privacy.personal_data` filter.

## [1.0.0-rc.4] - 2026-12-18

### Added

- Public sign-up: Settings > Sign-up lets anyone create an account from the sign-in page. New accounts get the role you choose and confirm their email before they get in. Roles that can manage users, settings, plugins, themes or updates are never offered.
- A Contributor role that writes and edits its own drafts but cannot publish or upload. It is the default role for new sign-ups.
- Settings > General has a site administration email. Security notices and plugin alerts go there when they have no address of their own; the installer fills it in, and existing sites get the oldest administrator's address.
- Settings > Privacy picks the privacy policy page. Every theme links it in the footer and in the page head, and the sign-up form, comment form and cookie banner link it too.
- Settings > Writing picks a default category for posts saved without one, from the dashboard or the API.
- Settings > Reading sets how many items the RSS feed lists and whether it carries the excerpt or the full text.
- Settings > Media sets the thumbnail, medium and large image sizes, and Tools > Regenerate image sizes remakes them for images already in the library.
- Tools > Personal data exports what the site stores about an email address as a JSON file, or erases it. Core and plugins describe their records through the `privacy.personal_data` filter; records kept for legal reasons, such as orders, are listed with the reason.

### Changed

- Accounts made by an administrator, the installer, the command line, the API or an import count as verified.
- A plugin or theme that requires a pre-release, such as `>=1.0.0-rc.4`, is refused on earlier pre-releases. A constraint without a pre-release still accepts them.
- Qalam Cookie Consent 1.0.1 links the privacy page from Settings when its own privacy link is empty.
- The page cache ignores campaign parameters such as `utm_*`, `fbclid` and `gclid`, and empties itself after any reorder and after terms, taxonomies, content types or field groups change.

### Fixed

- The demo restore links files that visitors left unchanged instead of writing them again. A host that refused to rewrite one unchanged file had stopped every nightly reset and ready-made site switch.
- Refreshing an expired cached page no longer logs "headers already sent", and the request's closing tasks run.

### Security

- PDF documents can no longer load files from URLs or stream wrappers.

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
