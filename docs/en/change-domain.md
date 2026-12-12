---
title: "Changing the site domain"
description: "Move a Qalam site to a new domain from the dashboard or the command line."
lang: en
dir: ltr
slug: change-domain
order: 25
---

# Changing the site domain

Qalam is not tied to a domain. Moving a site, for example from staging `new.example.com` to
`example.com`, only means telling Qalam its new address and fixing the links stored in the
content. Qalam does both in one step, and no server has to be contacted.

## Before you start

1. Point the new domain at the same hosting account and folder (cPanel: **Domains**), and issue
   an SSL certificate for it (**SSL/TLS Status → AutoSSL**).
2. Take a backup.

## Admin (no SSH needed)

**Settings → Change domain**. Enter the full new address, e.g. `https://example.com`, and
confirm. Requires the `settings.manage` permission.

## Command line

```bash
php artisan qalam:change-domain https://example.com --dry-run   # preview, changes nothing
php artisan qalam:change-domain https://example.com
```

## What happens

1. The URL is validated (`http`/`https`, valid host, no query or fragment; a sub-folder path is allowed).
2. `APP_URL` in `.env` is updated with an atomic write; all other lines are kept.
3. Config, route and view caches are cleared.
4. Content is updated: links and images that use the full old address (http/https, with or
   without `www.`) are rewritten in posts and custom menu links, and the stored HTML of every post
   is re-rendered (it contains absolute upload URLs). No revisions are created.
5. The page cache is flushed.

## Afterwards

- Open `https://example.com/admin` and sign in again (sessions are per domain).
- If `.env` sets `SESSION_DOMAIN`, update it; the tool warns when it does not match.
- Redirect the old domain to the new one (cPanel **Redirects**) for search engines.
- If you cached config for production, run `php artisan optimize` again.
- If the site is connected to a Qalam Market account, the account keeps showing the old domain
  until you disconnect and connect again from **Extensions → Connect to Qalam Market**. Updates
  and the Market keep working either way.

Uploads, media, settings (logo, favicon) and section images store relative paths and follow
`APP_URL` automatically.
