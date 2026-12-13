---
title: "Installing Qalam"
description: "Install Qalam on cPanel shared hosting, with Docker, or on your own computer for development."
lang: en
dir: ltr
slug: install
order: 20
---

# Installing Qalam

Qalam runs the same way on shared hosting and in Docker: no Redis, Node, Supervisor or root access is needed.

## Requirements

- PHP 8.3 or newer with: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`, `curl`, `zip`, `intl`, and `gd` or `imagick`
- MySQL 5.7+ or MariaDB 10.3+
- One cron job

The installer checks all of these for you.

## cPanel shared hosting


### 1. Choose the PHP version

cPanel → **Select PHP Version** (or **MultiPHP Manager**) → choose **8.3** or newer → enable the extensions listed above (most are on by default; check `intl`, `zip`, `fileinfo`).

### 2. Create the database

cPanel → **MySQL Databases**:

1. Create a database, e.g. `account_qalam`.
2. Create a user with a strong password.
3. Add the user to the database with **All Privileges**.

Keep the database name, user and password for step 5.

### 3. Upload Qalam

cPanel → **File Manager**:

- **Main site:** open `public_html`, upload `qalam-x.y.z.zip`, and **Extract** it. Move the contents of the `qalam` folder up into `public_html` (or extract it directly there). The included `.htaccess` routes everything to `public/` and blocks private folders.
- **Better (if your host allows it):** extract to `/home/account/qalam` and point the domain's **Document Root** to `/home/account/qalam/public` from **Domains**.

### 4. Folder permissions

These folders must be writable (755 is normal on cPanel): `storage`, `bootstrap/cache`, `public/uploads`, `plugins`, `themes`. The installer tells you if one is not.

### 5. Run the installer

Open `https://your-domain.com/install` and follow the steps:

1. Requirements check
2. Database: host `localhost`, port `3306`, and the details from step 2
3. Site name, site address (with `https://`), default language, and the administrator account

There is no license key and no registration. Qalam is free and works on any domain.

### 6. Add the cron job

cPanel → **Cron Jobs** → **Once Per Minute** (`* * * * *`):

```
cd /home/account/public_html && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

Use the folder where Qalam lives and the PHP path your host shows in the Cron Jobs page (for example `/opt/cpanel/ea-php83/root/usr/bin/php`). This one job publishes scheduled posts, processes the queue and looks for updates.

### 7. HTTPS

cPanel → **SSL/TLS Status** → run **AutoSSL**. Make sure the site address in Qalam starts with `https://`.

### 8. Moving to another domain

Qalam is not tied to a domain. To move from staging (e.g. `new.example.com`) to the final domain, use **Settings → Change domain** in the admin or `php artisan qalam:change-domain https://example.com`. See [Changing the site domain](change-domain.md).

### Troubleshooting

| Problem | Fix |
|---|---|
| Blank page or 500 error | Check `storage/logs/`. Usually a missing PHP extension or folder permission. |
| The installer opens again | `storage/app/qalam/installed.json` is missing or not writable. |
| Updates or Qalam Market cannot be reached | The site keeps working. Check that the server can open `https://api.qalamcms.com`, then try again. |
| A plugin broke the site | Add `QALAM_SAFE_MODE=true` to `.env`, then fix or remove the plugin from the admin. |
| Scheduled posts don't publish | The cron job is missing or uses the wrong PHP path. |
| Not sure what is wrong | Run `php artisan qalam:doctor`: it checks the server, database, cron, queue, cache, updates and plugins, and says how to fix each problem. |

## Docker

The official image runs Qalam with Apache and PHP 8.4, and a MariaDB container next to it. From the Qalam folder, create `docker/.env` with a database password (`QALAM_DB_PASSWORD=choose-a-long-random-password`), then:

```
docker compose -f docker/compose.yaml --env-file docker/.env up -d
```

Open http://localhost:8080/install and follow it, with database host `db`, database and user `qalam`, and the password you chose. The container runs the scheduler itself, so no cron job is needed.

- Put the container behind a reverse proxy for HTTPS and set `QALAM_TRUSTED_PROXIES`.
- Qalam updates itself from **System → Updates**; the `qalam` volume keeps the site between image updates.
- `docker compose -f docker/compose.yaml exec qalam php artisan qalam:doctor` checks the container.

`docker/README.md` lists every setting, image tag and the development setup.

## On your computer (development)

For working on Qalam, plugins or themes:

1. Install PHP 8.3+ with the extensions above, Composer and MySQL or MariaDB (Laravel Herd works well), or use Docker as below.
2. Clone the repository, run `composer install`, then build the admin theme with `npm ci && npm run build` (needs Node.js).
3. Serve the folder (Herd, or `php artisan serve`) and open the site: the installer starts.
4. Add sample content with `php artisan db:seed --class=DemoContentSeeder`.

With Docker instead of a local PHP:

```
composer install
docker compose -f docker/compose.dev.yaml up -d
```

This mounts your folder into the container, so changes show at once. Add `--profile mail` for Mailpit and `--profile vite` for the Vite dev server, and set `QALAM_XDEBUG=on` to build with Xdebug. See `docker/README.md`.

Useful commands while developing: `qalam:make:plugin`, `qalam:make:theme`, `qalam:hooks:list`, `qalam:doctor` and `qalam:cache:flush`. See the [command-line reference](cli.md).
