---
title: "Updates, health and backups"
description: "How Qalam checks the site after an update and rolls back on failure, the /qalam-health endpoint, the update window, and scheduled backups."
lang: en
dir: ltr
slug: operations
order: 28
---

# Updates, health and backups

## Checking the site after an update

After a core update has installed its files and run its migrations, Qalam opens the home page, a published post, the dashboard sign-in page and the API index as a visitor would. The site stays in maintenance mode while it does this; the requests carry a one-time token that lets them through. If any of them answers with a server error, the update is rolled back to the copy taken before it and the update history shows **Rolled back** with the reason `health_check`. The progress screen shows this step as **Checking the site works**.

After a plugin is updated, the same check runs once the request that finished the upgrade has been answered. If it fails, the plugin's previous version is restored, the plugin shows the error on the Plugins page and the same version is not checked again for an hour.

If the site cannot reach its own address (some hosts block requests from the server to itself), the check is skipped and the update keeps going. Set `QALAM_UPDATE_HEALTH_CHECK=false` in `.env` to turn the check off.

## The health endpoint

`GET /qalam-health` answers with JSON and is never cached:

```json
{"status": "ok", "checks": {"database": "ok", "cache": "ok", "storage": "ok"}}
```

`status` is `ok` (HTTP 200), `fail` (HTTP 503, with the failing check set to `fail`) or `not_installed` (HTTP 200, before installation, when the database and cache are not checked). It shows no settings or paths, so monitoring tools and load balancers can call it. The Docker image uses it as its `HEALTHCHECK`.

## The update window

Under **System → Updates**, **Install automatic updates only at set times** limits automatic security updates to chosen days and hours in the site's time zone. A window from 23:00 to 04:00 runs past midnight and belongs to the day it starts. Outside the window the update waits; Qalam checks every hour. A security release that already failed or was rolled back on this site is not tried again automatically. Updates you start yourself are not limited by the window.

## Scheduled backups

Under **Site → Backups** you choose:

- how often: off, daily, weekly (Friday) or monthly (the 1st), and the time, in the site's time zone;
- what goes in: the database always, uploaded files (on by default), plugins and themes (off by default);
- how many backups to keep on the server (5 by default) and on the remote (10 by default);
- where to send a copy: nowhere, FTP or FTPS, SFTP (with an optional host key) or S3 and S3-compatible storage. FTPS encrypts the transfer but cannot verify the server's certificate; prefer SFTP with a host key, or S3;
- whether to email administrators when a backup fails.

Passwords and keys are stored encrypted and are never shown again. From the same page you can make a backup now, download, restore or delete one, and make a package to move the site to a new address.

Google Drive, Dropbox and OneDrive come from the **Qalam Backup** plugin (2.0.0 or later), which now only adds these cloud destinations. A plugin can add its own destination with the `backups.remotes` filter:

```php
Hooks::filter('backups.remotes', function (array $remotes) {
    $remotes['my-store'] = [
        'label' => 'My storage',
        'make' => fn () => new MyStoreRemote(),        // implements App\Core\Backup\Remote\Remote
        'settings' => MySettingsPage::getUrl(panel: 'admin'),  // optional
    ];

    return $remotes;
});
```

The key must be lower-case letters, digits and dashes, and cannot replace `ftp`, `sftp` or `s3`.
