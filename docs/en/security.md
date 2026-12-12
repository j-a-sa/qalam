---
title: "Security for developers"
description: "The rules every Qalam plugin and theme must follow: escaping, queries, permissions, secrets, outgoing requests, uploads, declared permissions, CSP and the audit log, and what protects every site."
lang: en
dir: ltr
slug: security
order: 80
---

# Security for developers

A plugin runs with the same rights as Qalam itself, on sites that hold other people's data. Marketplace reviewers check the points below, and a confirmed problem leads to a security advisory on every site that installed your item.

## Output

- Blade `{{ }}` and Twig `{{ }}` escape for you. Use `{!! !!}` or `|raw` only for HTML you built from escaped parts, or for post content that Qalam already cleaned.
- In PHP that returns HTML (editor blocks' `toHtml()`, filters on `post.content` or `head.tags`), pass every value through `e()`.
- Put values in HTML attributes with quotes, and in JavaScript with `@js()` or `json_encode()` with `JSON_HEX_TAG`.

## Database

- Use Eloquent or the query builder with bound values. Never put request data into `DB::raw()`, `whereRaw()` or `orderByRaw()`.
- Accept column names for sorting only from a list you wrote.
- Prefix your tables with your slug, and drop them in your migrations' `down()`.

## Permissions

- Every admin page and resource checks access in `canAccess()` (and Filament policies for resources). Qalam's permissions include `posts.edit_any`, `posts.publish`, `pages.manage`, `media.manage`, `users.manage`, `settings.manage`, `plugins.manage`, `themes.manage` and `updates.manage`. Check `$user->can('settings.manage')`, not a role name.
- Every public route that changes something checks who is asking. Web routes get CSRF protection from the `web` group; do not exclude them.
- API routes in `api.php` that write need `auth:sanctum` and an ability, for example `->middleware(['auth:sanctum', 'ability:content:write'])`. Add your own abilities with the `api.abilities` filter.
- Artisan commands you add run as the server user; they must not offer a way around these checks to web requests.

## Secrets

- Store keys and passwords in a `password` field in `settings.json`. Qalam encrypts them, and `$this->setting()` decrypts them.
- Never log secrets, never send them to the browser, and never include them in API responses or webhooks.
- Do not ship keys of your own in the package.

## Outgoing requests

- Use Laravel's `Http` client with a timeout. Never let a visitor choose the address your server calls (server-side request forgery). If an administrator sets an address, check it with `App\Api\Webhooks\UrlGuard::resolve($url)`: it throws for private and local addresses unless the site owner allowed them with `QALAM_WEBHOOKS_ALLOW_PRIVATE`.
- A failed call to another service must not break the page: catch the error and log it.

## Files and uploads

- Store uploads through Laravel's `Storage` with a name you generate. Check the type from the content, not the extension, and refuse PHP and HTML.
- For images and documents, use `App\Core\Media\UploadGuard::inspect($path)`. It returns the real type found in the content, or `null` for a type the media library does not accept, and it cleans SVG files: scripts, event attributes, entities and outside links are removed. `UploadGuard::accepted()` lists the accepted types; the `media.upload.types` filter can only narrow it.
- Qalam writes `public/uploads/.htaccess`, which stops scripts from running in the uploads folder on Apache and LiteSpeed. `qalam:doctor` checks it and puts it back when it is missing or changed. Do not write your own `.htaccess` there.
- Never build a path from request data without `basename()`, and never `include` a file whose path a visitor can influence.

## Permissions your plugin declares

List what your plugin uses in `permissions` in `plugin.json`. Qalam shows the list before an install, and shows what is new before an update.

| Permission | Declare it when your plugin |
|---|---|
| `db` | has migrations or its own tables |
| `http-outbound` | calls another server with Laravel's `Http` client |
| `filesystem` | writes files outside the database (exports, caches, generated files) |
| `mail` | sends email |
| `api-routes` | has an `api.php` |
| `admin-pages` | adds dashboard pages, resources or menu items |
| `cron` | schedules tasks in `schedule()` |

This is a notice, not a sandbox: a plugin still runs with Qalam's rights. When Qalam sees a use that was not declared (a migrations folder, an `api.php`, scheduled tasks, dashboard items, outgoing requests or email), it records `plugin.permission_exceeded` in the audit log at most once a day, shows a notice on the plugin's card, and fires the `plugin.permission_exceeded` action. Marketplace reviewers compare the list with the code.

## Content Security Policy

Qalam sends a Content Security Policy on the public site, in report-only mode by default. An administrator can enforce it under Security > Settings. Scripts run only when they carry the page's nonce:

- In Twig: `<script nonce="{{ csp_nonce() }}">`. Output from `qalam_head()` and `hook()` gets the nonce automatically.
- In Blade: `<script nonce="{{ \App\Core\Security\Csp::nonce() }}">`.
- Scripts that a nonced script loads are allowed (`strict-dynamic`). Inline event attributes such as `onclick` and `javascript:` links are not; attach listeners from a script instead.
- Pages kept in the page cache share one nonce until the cache is cleared, so a nonce is not a secret. Never put request data in a script.

Reports reach `POST /qalam/csp-report` and are listed under Security > Settings, grouped by blocked address.

## Audit log

Qalam records sign-ins, failed sign-ins, lockouts, dashboard changes to content, settings, users, plugins and themes, API requests that write, and Artisan commands. To record an event of your own:

```php
\App\Core\Audit\Audit::record('my-plugin.export', $post, ['rows' => 120]);
```

Name events `<your-slug>.<event>`. Keys that look like passwords, tokens or secrets are masked before saving. The `audit.entry` filter receives each entry before it is saved, and `audit.quiet_models` lists models whose changes are not recorded, such as counters. Old entries are removed nightly after the days set under Security > Settings (180 by default, 0 keeps them).

## Code that is refused

- `eval`, `exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen` and backticks need a clear reason in the Marketplace description, and are refused when the reason is weak.
- Obfuscated or encoded code, code downloaded at run time, and calls home that the description does not mention are refused.
- Themes may not contain PHP or executable files at all; they run in a Twig sandbox.

## Mistakes

Plugins run under **safe mode**: an exception in `register()` or `boot()` turns the plugin off, and one inside a hook is recorded against it. That keeps the site up, but it is not a security boundary. If you find a security problem in your own item, publish the fix and tell the Qalam team, who publish an advisory so sites update. To report a problem in Qalam itself, follow [SECURITY.md](../../SECURITY.md).

## What protects every site

Site owners manage these under Security in the dashboard. Your code should work with all of them turned on.

- **Sign-in limits.** After 5 wrong passwords in 15 minutes for one email from one address, sign-in is locked for 15 minutes. One address is also limited across all emails (4 times the limit), and one account across all addresses (10 times). Each new lockout of the same kind doubles, up to a day. Administrators are emailed.
- **New devices.** A sign-in from a browser the account has not used before sends the user an email with the device, address and time.
- **Passkeys.** Staff can sign in with a passkey (fingerprint, face or a security key) and keep 8 one-time recovery codes. Passkeys also satisfy two-factor sign-in.
- **Password confirmation.** Adding a passkey, getting new recovery codes and creating an API token ask for the account password again. One confirmation lasts 15 minutes; after five wrong tries in a minute, wait a minute.
- **Sessions.** Account security shows the user's signed-in devices and passkeys, and signs out the others.
- **Passwords.** A minimum length (10 by default), and, when the owner turns it on, a check against known leaked passwords (Have I Been Pwned, k-anonymity: only the first 5 characters of the SHA-1 hash leave the server). Two-factor sign-in can be required by role.
- **Headers.** HSTS on HTTPS sites, `X-Frame-Options`, `Permissions-Policy`, `Referrer-Policy`, `X-Content-Type-Options` and the Content Security Policy above.
- **Core files.** Every release carries a signed list of its files' SHA-256 checksums (`.qalam-manifest.json` and `.qalam-manifest.sig`). Each night, and after every update, Qalam compares its own files with the list and looks for scripts in the upload folders. Changes are shown under Security > Core files and emailed once. `php artisan qalam:integrity` runs the same check.
- **Security releases.** After the daily update check, a release marked as a security release is installed by itself (on the Updates page, on by default), unless an active plugin or theme may not work with it. The files are staged and the scheduler finishes the update a minute later, with the usual backup and rollback.
