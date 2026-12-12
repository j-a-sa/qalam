# Changelog

All notable changes to Qalam are listed here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and Qalam uses [Semantic Versioning](https://semver.org/) as described in `docs/en/versioning.md`.

## [Unreleased]

### Changed

- Qalam is now free software under the GNU General Public License, version 2 or later, like WordPress. The license is in the `LICENSE` file and explained in [docs/en/license.md](docs/en/license.md).
- The "Powered by Qalam" badge is on by default and can be turned off in Settings → General. Turning it off also removes the generator tag and the `X-Powered-By: Qalam` header.

### Removed

- The terms of use and their acceptance step in the installer, and the `--accept-terms` option of `qalam:install`.

## [1.0.0-rc.1] - 2026-12-12

The first release candidate of Qalam 1.0. Everything Qalam does is listed in [docs/en/features.md](docs/en/features.md) ([Arabic](docs/ar/features.md)).

Versions before 1.0 were development releases, and their history is not carried over. A site on a 0.x version needs a fresh install: the update check does not offer it 1.0.
