---
title: "Moving content and working independently"
description: "Export and import a whole site, move from WordPress, install packages from a ZIP or another source, and keep working when the Qalam servers are down."
lang: en
dir: ltr
slug: moving
order: 27
---

# Moving content and working independently

Your content belongs to you. Qalam can export all of it in an open, documented format, import it into another Qalam site, bring a WordPress site across, and keep working when the Qalam Market servers cannot be reached.

## Exporting a site

From the dashboard: **Maintenance > Tools > Export and import > Export the site**. The export runs in small steps, so it works on shared hosting, and the last three exports are kept for download.

From the command line:

```bash
php artisan qalam:export
php artisan qalam:export --output=/home/me/site.zip
```

The export is a ZIP file with:

| File | What it holds |
|---|---|
| `manifest.json` | The format name and version, the Qalam version, the site address and languages, and a count for each collection |
| `users.jsonl` | Name, email, profile and roles. Never passwords, two-factor secrets or tokens |
| `categories.jsonl`, `tags.jsonl` | Categories with their parents, and tags |
| `content_types.jsonl`, `field_groups.jsonl`, `taxonomies.jsonl`, `terms.jsonl` | Custom content types, field groups, taxonomies and their terms |
| `media.jsonl` and `media/` | The media library records and the files themselves, with their sizes and modern formats |
| `posts.jsonl` | Posts, pages and custom content, with translations, categories, tags, terms and custom field values |
| `menus.jsonl` | Menus with their items |
| `settings.jsonl` | Site settings, without passwords, keys and tokens, and without the installation's own state |

Each `.jsonl` file has one JSON object per line. The format is described by a JSON Schema in [`docs/export-format.schema.json`](../export-format.schema.json), so other tools can read and write it.

## Importing a site

From the dashboard: **Maintenance > Tools > Export and import**, choose the ZIP, then **Import**. The dashboard accepts files up to the server's upload limit (12 MB at most); use the command line for bigger sites.

```bash
php artisan qalam:import /path/to/site.zip
php artisan qalam:import site.zip --no-users --no-settings --user=admin@example.com
```

| Option | What it does |
|---|---|
| `--no-users` | Does not create users that are not on this site. Their posts go to the user given with `--user`, or have no author |
| `--no-settings` | Keeps this site's settings |
| `--user=` | The email of the user who owns posts whose author is not imported |

What the import does:

- **Nothing is overwritten.** A user with the same email, a category or tag with the same slug and language, a post with the same type, language and slug, a menu with the same name, and a file with the same path and size are linked to, not replaced. A post in the trash with the same slug is restored. Importing the same file twice changes nothing the second time.
- **Ids and links are remapped.** Authors, parents, categories, featured images, custom field values that point to media or other posts, menu items and translations all point to the new records. Links to the old site's address in content, menus and settings are rewritten to this site's address.
- **New users get a random password**, and choose their own with "Forgot password". Roles are given only when they exist here.
- **This site's secrets stay.** Settings that hold passwords, keys or tokens are never exported, and the ones already set here are kept.
- **Unsafe archives are refused**: paths that leave the folder, unknown files, more than 200,000 entries and script files in `media/`.

## Moving from WordPress

Activate the **Import** plugin, then open its page and choose a WordPress export file (WXR, from **Tools > Export** in WordPress), a Blogger backup, or the address of a WordPress or Blogger site.

From a WordPress export, Qalam imports:

- posts and pages, drafts if you ask, and categories (with their parents) and tags;
- featured and inline images, copied into the media library in the background;
- **authors**, when you turn on "Import authors": each post keeps its WordPress author. An account with the same email is used, or a new one is created with the Author role, and new authors set their password with "Forgot password". With the option off, every post belongs to you;
- approved comments, when the Comments plugin is active;
- menus, when you ask;
- **links between the imported posts**: links to the old address of an imported post or page (including `?p=12` and `?page_id=12`), category or tag now point to its Qalam address. Links to other sites are left alone;
- **301 redirects** from the old WordPress addresses, when the SEO plugin is active, so search engines and old links reach the new pages.

## Installing a package from a ZIP

Administrators can upload a plugin (**Plugins > Upload**) or a theme (**Appearance > Themes > Upload**). Before installing, Qalam checks the file against Qalam Market and any extra source:

- **Signed**: the file is exactly a release a source published and signed. It installs at once.
- **Not signed**: no source has this exact file (a private plugin, an old version, or a changed file). Qalam explains the risk and installs it only after you choose **I trust it, install anyway**.
- **Not checked**: no source could be reached. The same warning applies.

## Extra market sources

**Marketplace > Sources** adds up to five other stores, for example a company's private repository. Each needs:

| Field | Example |
|---|---|
| Name | Company repo |
| API address | `https://plugins.example.com/api/v1` (https only) |
| Public signing key | The source's Ed25519 public key in base64, 44 characters |

A source uses the same protocol as Qalam Market:

| Request | Answer |
|---|---|
| `GET {address}/market/items?type=&q=&page=` | `{"data": [items], "meta": {"page", "last_page", "total"}}` |
| `GET {address}/market/items/{slug}` | One item, with `version: {number, sha256, signature, download_url, requires_qalam, requires_php}` |
| `POST {address}/market/updates` with `{"installed": {"slug": "version"}}` | `{"updates": [items], "deprecated": [], "withdrawn": [], "advisories": []}` |

`signature` is the base64 Ed25519 detached signature of the ZIP's SHA-256 (as hex text), made with the source's private key, and `download_url` must be on the source's own host. Free items need `"free": true`.

When the Marketplace has more than one source, it shows a tab for each. Every installed item remembers where it came from, and its updates come only from there. Qalam sends its anonymous site identifier only to Qalam Market, never to other sources.

## When the Qalam servers are down

The site, the dashboard and every installed plugin and theme work without `api.qalamcms.com`:

- The public site, the dashboard, and the Plugins and Themes pages make no request to the market while they load.
- Every request to the market gives up after a few seconds (3 to connect, 8 at most, 5 for the catalog).
- The catalog and the list of updates are cached. When the market cannot be reached, the last copy is shown with the time it was saved, and Qalam waits two minutes before trying again.
- Updates, the marketplace, the site connection and reports show a plain message ("could not be reached, the site keeps working as it is") instead of an error.
