---
title: "Publishing to the Marketplace"
description: "Publish a plugin or theme in the Qalam Marketplace: accounts, packages, review, signing, updates, withdrawals, reports and advisories."
lang: en
dir: ltr
slug: publishing
order: 90
---

# Publishing to the Marketplace

Every item in the Qalam Marketplace is free and installs on any site with no key and no registration.

## Before you publish

- `plugin.json` or `theme.json` has a `slug`, a `version` and `requires.qalam` set to the oldest Qalam version you tested. See [Versions and deprecations](versioning.md).
- The item works in Arabic (RTL) and English (LTR).
- Your tests pass (`vendor/bin/pest plugins/my-plugin/tests`), and `php artisan qalam:doctor` shows no error for it.
- You followed [Security for developers](security.md).
- `CHANGELOG.md` says what changed in this version.

## Publish

1. Open `https://qalamcms.com/market`, choose **Create a developer account** and sign in with a J-A account that has a confirmed email. Your developer account is created on first sign-in, and the developer portal opens at `https://qalamcms.com/developer`.
2. Add an item, choose its type and a slug. The slug must match the `slug` in your manifest and cannot change later. Every slug that starts with `qalam-` is reserved for the Qalam team, and so are `qalam`, `hello-qalam`, `admin`, `market` and `api`.
3. Upload a ZIP of the folder (`your-slug/…` with the manifest inside), with a changelog. Each upload must carry a higher `version` than the latest version that was not rejected, and a version number that was uploaded once cannot be used again, even after a rejection. You can have up to 5 versions waiting for review at a time.
4. Every version is scanned and reviewed before it appears in the store. Themes may not contain PHP or executable files; plugins that call `eval`, `exec`, `shell_exec` and similar functions need a clear reason in the description.
5. Once approved, the package is signed by Jumaat Alamal. Sites install and update it from **System → Marketplace** or with `php artisan qalam:plugin:install your-slug`, and Qalam refuses any package whose signature does not verify.

## After you publish

- **Updates.** Sites see your new version on their Updates page, and can install it from the dashboard or with `php artisan qalam:plugin:update your-slug`. If an update goes wrong, site owners can go back with `qalam:plugin:rollback`.
- **Withdrawal.** If a problem is found after approval, the Qalam team can withdraw that version or suspend the whole item. Sites that installed a withdrawn version see a warning asking them to update or turn it off. Publish a fixed version as soon as you can.
- **Reports.** Site owners can report your item from their dashboard. You see reports under **Reports** in the developer portal, without the reporting site's address. Security reports reach the Qalam team immediately.
- **Security advisories.** When a security problem is confirmed, the Qalam team publishes an advisory with its severity, the affected versions and the version that fixes it. Every site with an affected version sees it; serious ones also show a banner in the dashboard and are emailed to administrators. Send the fix first: an advisory with a fixed version tells site owners to update, one without tells them to turn the item off.
