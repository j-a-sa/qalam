---
title: "Quick start"
description: "Get a Qalam site running, add sample content and create your first plugin."
lang: en
dir: ltr
slug: quick-start
order: 10
---

# Quick start

## 1. Get a site running

Pick one:

- **cPanel hosting:** upload the Qalam ZIP, create a MySQL database, and open `/install`. Details in [Installing Qalam](install.md#cpanel-shared-hosting).
- **Docker:** from the Qalam folder, create `docker/.env` with `QALAM_DB_PASSWORD=…`, run `docker compose -f docker/compose.yaml --env-file docker/.env up -d`, and open http://localhost:8080/install.
- **Your computer:** `composer install`, serve the folder with Laravel Herd or `php artisan serve`, and open the site.

The installer checks the server, connects the database, and creates the administrator. There is no license key and no registration.

## 2. Check it

```
php artisan qalam:doctor
```

The doctor checks the server, database, cron job, queue, cache, pending updates and plugins, and says how to fix anything it finds. In Docker it also checks the scheduler, the volume and the reverse proxy.

## 3. Add sample content

```
php artisan db:seed --class=DemoContentSeeder
```

This adds Arabic and English posts, pages, categories, tags, images and menus.

## 4. Create a plugin

```
php artisan qalam:make:plugin my-plugin --name="My Plugin"
php artisan qalam:plugin:activate my-plugin
```

Open `plugins/my-plugin/src/Plugin.php`. The scaffold already adds a line under every post (set its text in **Plugins → My Plugin → Settings**), records published posts in its own table, adds a page to the sitemap and answers on `/my-plugin`. Run its test:

```
vendor/bin/pest plugins/my-plugin/tests
```

Then read [Building plugins](plugins.md) and the [hooks reference](hooks.md).

## 5. Create a theme

```
php artisan qalam:make:theme my-theme --child-of=qalam-default
php artisan qalam:theme:activate my-theme
```

A child theme starts nearly empty and inherits everything from its parent. Change `themes/my-theme/assets/style.css` and the templates you want. See [Building themes](themes.md).

## 6. Watch your hooks

Turn on **System → Maintenance & Tools → System info → Hook debugging**. Every page then shows administrators which hooks ran, how many listeners each had and the time each plugin took. Turn it off when you are done.

Every command also answers in Arabic (`--lang=ar`) and as JSON for scripts (`--json`). See the [command-line reference](cli.md).
