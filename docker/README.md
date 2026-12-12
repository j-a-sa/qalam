# Qalam in Docker

The image is built from the same release zip that cPanel sites download (`build/dist/qalam-<version>.zip`), on PHP 8.4 with Apache and every extension Qalam needs.

## Run it

1. Create `docker/.env` with a database password:

   ```
   QALAM_DB_PASSWORD=choose-a-long-random-password
   QALAM_PORT=8080
   ```

2. Start Qalam and MariaDB:

   ```
   docker compose -f docker/compose.yaml --env-file docker/.env up -d
   ```

3. Open `http://localhost:8080/install` and use these database details:

   | Field | Value |
   |---|---|
   | Host | `db` |
   | Port | `3306` |
   | Database name | `qalam` |
   | Username | `qalam` |
   | Password | the `QALAM_DB_PASSWORD` you chose |

The compose file uses `ghcr.io/imodyhk/qalam:latest`. Set `QALAM_TAG` in `docker/.env` to pin a version (for example `1.0.0`), or `QALAM_IMAGE=qalam` to use an image you built yourself.

The site files live in the `qalam` volume and the database in the `db` volume, so both survive a container restart or recreate.

## Scheduled tasks

The container runs `php artisan schedule:run` every minute once Qalam is installed. That publishes scheduled posts, processes the queue and checks for updates. Set `QALAM_SCHEDULER=off` to turn it off, for example when another container or the host runs the scheduler.

## Updates

On first start the image copies Qalam into the `qalam` volume. After that Qalam updates itself from **System → Updates**, like any other site. A newer image does not overwrite an installed site; it only matters for new installs.

## HTTPS

The container serves plain HTTP on port 80. Put it behind a reverse proxy (Caddy, Traefik, nginx) that handles HTTPS, and use the `https://` address as the site URL in the installer.

Also set `QALAM_TRUSTED_PROXIES` on the `qalam` service so Qalam trusts the proxy's `X-Forwarded-*` headers. Without it, links and redirects may use `http://`. `php artisan qalam:doctor` warns when the site uses HTTPS and no proxy is trusted.

```yaml
  qalam:
    environment:
      QALAM_TRUSTED_PROXIES: "*"
```

## Settings from the environment

Set these under `environment:` on the `qalam` service, or in `.env` on a normal install.

| Variable | Default | What it does |
|---|---|---|
| `QALAM_SCHEDULER` | `on` | Docker only. `off` stops the container from running `schedule:run` every minute. |
| `QALAM_TRUSTED_PROXIES` | empty | Addresses of reverse proxies to trust, comma separated, or `*` for any. |
| `QALAM_WEBHOOKS_ALLOW_PRIVATE` | `false` | `true` lets webhooks call private and local addresses (for example another container). Keep it off on shared servers. |
| `QALAM_HOOK_DEBUG` | `false` | `true` shows administrators the hook debug toolbar on every page. It can also be turned on in **System → Maintenance & Tools → System info**. |
| `MEILISEARCH_HOST`, `MEILISEARCH_KEY` | empty | Meilisearch address and key. When set, they replace the fields in **Search** settings (see [Search](#search)). `QALAM_SEARCH_ENGINE` forces `tntsearch`, `meilisearch` or `database`. |
| `QALAM_SAFE_MODE` | `false` | `true` loads no plugins, to reach the dashboard after a plugin broke the site. |
| `QALAM_REDIS_HOST` | empty | Redis host for the object cache, `redis` with the `cache` profile (see [Cache](#cache)). |
| `QALAM_OBJECT_CACHE` | `auto` | Forces the object cache: `redis`, `apcu` or `file`. |
| `QALAM_OPCACHE_PRELOAD` | `0` | `1` preloads Laravel, Symfony and Twig into OPcache. Restart the container after every in-app update while it is on. |
| `QALAM_AUTO_OPTIMIZE` | `true` | `false` stops Qalam from caching config, routes, views and events after updates and plugin changes. |

Run `docker compose -f docker/compose.yaml exec qalam php artisan qalam:doctor` to check the container: scheduler, volume, reverse proxy, database, queue, cache and plugins.

## Search

Qalam searches with TNTSearch (built in, stored in `storage/app/search`) and falls back to the database. To use Meilisearch instead, start the optional `meilisearch` service with the `search` profile and point Qalam at it in `docker/.env`:

```
QALAM_MEILISEARCH_HOST=http://meilisearch:7700
QALAM_MEILISEARCH_KEY=a-long-random-key-of-at-least-16-characters
```

```
docker compose -f docker/compose.yaml --env-file docker/.env --profile search up -d
docker compose -f docker/compose.yaml exec qalam php artisan qalam:search:reindex
```

Meilisearch runs in production mode, so it does not start without `QALAM_MEILISEARCH_KEY`. Its port is not published; only the `qalam` container reaches it. Set `QALAM_MEILISEARCH_TAG` to pin another Meilisearch version. While Meilisearch is unreachable, search uses the database. **System → Content model → Search** shows the engine in use and rebuilds the index.

## Cache

Pages are cached on disk and served before Laravel starts. Settings, menus, terms and theme fragments use an object cache: APCu (built into the image) by default, or Redis when you start the optional `redis` service with the `cache` profile:

```
QALAM_REDIS_HOST=redis
```

```
docker compose -f docker/compose.yaml --env-file docker/.env --profile cache up -d
```

Redis keeps nothing on disk and evicts the oldest keys at `QALAM_REDIS_MEMORY` (default `128mb`); `QALAM_REDIS_TAG` pins another version. Its port is not published. See [Performance and caching](../docs/en/performance.md) for every layer and for `qalam:benchmark`.

## Image tags

| Tag | Meaning |
|---|---|
| `1.2.3` | exactly this version |
| `1.2` | newest 1.2.x |
| `1` | newest 1.x |
| `latest` | newest release |
| `1.3.0-rc.1`, `rc` | a release candidate, and the newest one |

Release candidates of 1.0.0 also take `latest`, since there is no earlier stable release.

## Build the image

After a release build, from the Qalam folder:

```
powershell -File docker\build.ps1 -Version 1.0.0
```

To publish to a registry, sign in first (`docker login`), then:

```
powershell -File docker\build.ps1 -Version 1.0.0 -Image ghcr.io/<owner>/qalam -Push
```

## Development

`compose.dev.yaml` runs Qalam from this source folder instead of a release, for working on core, plugins and themes. It mounts the folder into the container, so changes show without a rebuild. It does not use `compose.yaml` or `build.ps1`.

From the Qalam folder, with `vendor/` installed (`composer install`):

```
docker compose -f docker/compose.dev.yaml up -d
```

The site is on http://localhost:8080 and MariaDB on `127.0.0.1:3307` (user `qalam`). The container's `DB_*` settings override the ones in `.env`. The `scheduler` service runs `schedule:run` every minute.

| Option | How |
|---|---|
| Mailpit (catches all mail, web UI on http://localhost:8025) | add `--profile mail` and set `QALAM_DEV_MAILER=smtp` |
| Meilisearch (http://localhost:7700, key `qalam-dev-meilisearch-key`) | add `--profile search` and set `QALAM_DEV_MEILISEARCH_HOST=http://meilisearch:7700` |
| Redis object cache (port 6379 on 127.0.0.1) | add `--profile cache` and set `QALAM_DEV_REDIS_HOST=redis` |
| Vite dev server for the admin assets | add `--profile vite` |
| Xdebug (port 9003, start with the `XDEBUG_TRIGGER` cookie or query) | set `QALAM_XDEBUG=on`, then `docker compose -f docker/compose.dev.yaml build` |
| Hook debug toolbar | set `QALAM_HOOK_DEBUG=true` |
| Database password | `QALAM_DEV_DB_PASSWORD` (dev only; the port listens on 127.0.0.1) |

In a fresh clone, open the site and follow the installer, with database host `db`, user `qalam` and the dev password. In a folder that is already installed (it has `.env` and the installed marker), create the tables and an administrator yourself. Then fill the site with Arabic and English sample content:

```
docker compose -f docker/compose.dev.yaml exec qalam php artisan migrate --force
docker compose -f docker/compose.dev.yaml exec qalam php artisan qalam:user:create you@example.com --role=admin
docker compose -f docker/compose.dev.yaml exec qalam php artisan db:seed --class=DemoContentSeeder
```

The container shares `storage/` and `public/uploads/` with your folder, so uploads and logs from the dev site appear there. `docker compose -f docker/compose.dev.yaml down -v` stops everything and deletes the dev database.
