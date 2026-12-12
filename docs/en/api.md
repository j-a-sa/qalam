---
title: "REST API"
description: "Endpoints, tokens and abilities, errors, webhooks, headless mode and plugin endpoints of the Qalam REST API v1."
lang: en
dir: ltr
slug: api
order: 50
---

# REST API (v1)

Qalam serves a JSON API under `/api/v1`. The admin dashboard has an **API** section with three pages: settings, API tokens and webhooks. Administrators can read the generated OpenAPI 3.1 description at `/api/docs` (JSON at `/api/docs.json`).

## Turning it on

The API is on by default. In **API → API settings** you can:

- turn the API off (every `/api/v1` request then answers 404 `api_disabled`);
- list the browser origins allowed to call it (CORS), one per line, or `*`;
- set the request limits per minute for each token and for each visitor address;
- set how long draft preview links stay valid;
- turn on **headless mode** (see below).

## Authentication

Reading published content needs no token. Everything else uses a bearer token:

```http
Authorization: Bearer 12|qalam_xxxxxxxxxxxxxxxx
```

Create tokens in **API → API tokens**. Each token belongs to the user who created it and can never do more than that user's role allows. A token also has abilities that narrow it further:

| Ability | Allows |
|---|---|
| `content:read` | drafts, private content, revisions, autosaves, preview links, the media library |
| `content:write` | create, edit and delete posts, pages, categories, tags and menus (includes `content:read`) |
| `media:write` | upload, edit, move and delete media |
| `settings:write` | change the public site settings |
| `users:read` | private user fields (email, roles) |
| `users:write` | create, edit and delete users |

Plugins can add abilities with the `api.abilities` filter. Tokens may have an expiry date; the tokens page shows when each one was last used. The plain token is shown once, when it is created. Changing or resetting a user's password revokes all of their tokens.

While the site is in maintenance or coming-soon mode, requests without a token answer 503 `maintenance` (except from the allowed IP addresses); requests with a token work as usual.

## Requests and responses

- Send `Accept-Language: en` (or `ar`, or any enabled language) to get messages in that language; responses carry `Content-Language`.
- Lists are paginated: `?page=2&per_page=20` (`per_page` up to 100). The response has `data`, `links` and `meta`.
- Sort with `?sort=-published_at,title` (a leading `-` means descending).
- Search with `?search=word`. Posts, pages and entries use [site search](search.md) (Arabic normalization and stemming) and come back best match first unless you pass `sort`.
- Expand relations with `?include=author,categories,tags,featured_media,parent,translations`.
- Ask for fewer fields with `?fields=id,title,slug` (`id` is always kept).
- Posts and pages accept `locale`, `slug`, `status` (`published` by default; `any` for editors), `category`, `tag`, `author`, `parent`, `translation_group`, `after` and `before`.
- A post or page can be fetched by id or slug: `/api/v1/posts/hello-world`.

## Errors

Errors follow RFC 9457 (`application/problem+json`):

```json
{
  "type": "tag:qalamcms.com,2026:problem:missing_ability",
  "title": "Missing permission",
  "status": 403,
  "detail": "This token does not have the content:write ability.",
  "instance": "/api/v1/posts",
  "code": "missing_ability",
  "ability": "content:write"
}
```

Validation errors (422) add an `errors` object keyed by field. Rate limits answer 429 with `Retry-After`.

## Endpoints

| Method and path | Token |
|---|---|
| `GET /api/v1` | — |
| `GET /settings` · `PATCH /settings` | — · `settings:write` |
| `GET /posts` · `GET /posts/{id\|slug}` | — |
| `POST /posts` · `PATCH /posts/{id}` · `DELETE /posts/{id}` | `content:write` |
| `GET /posts/{id}/revisions` · `GET /revisions/{id}` · `POST /revisions/{id}/restore` | `content:read` · `content:read` · `content:write` |
| `GET\|PUT\|DELETE /posts/{id}/autosave` | `content:read` / `content:write` |
| `POST /posts/{id}/preview-link` · `GET /preview/{id}?signature=…` | `content:read` · signed link |
| `/pages…` | same as posts |
| `GET /types` | — |
| `GET\|POST /content/{type}` · `GET\|PATCH\|DELETE /content/{type}/{id}` | same as posts, for any [content type](content-types.md) |
| `GET /categories` · `GET /tags` (and `/{id\|slug}`) | — |
| `POST\|PATCH\|DELETE /categories…` · `/tags…` | `content:write` |
| `GET /media` · `GET /media/{id}` | `content:read` |
| `POST /media` (multipart `file`) · `PATCH /media/{id}` · `POST /media/move` · `DELETE /media/{id}` | `media:write` |
| `GET /menus` · `GET /menus/{id}` | — |
| `POST\|PATCH\|DELETE /menus…` | `content:write` |
| `GET /users` · `GET /users/{id\|slug}` · `GET /users/me` | — · — · any token |
| `POST\|PATCH\|DELETE /users…` | `users:write` |

Posts, pages and entries carry their custom field values in `fields`; lists add them with `?include=fields`.

Post content is sent either as `content_html` or as an editor document (`content: {"type": "doc", ...}`). Public responses return the rendered HTML in `content.html`; editors also get `content.document`.

Media `alt` and `caption` take a string (saved for the request language) or an object such as `{"ar": "…", "en": "…"}`.

## Draft previews

`POST /posts/{id}/preview-link` returns a signed URL that shows the draft to anyone holding it, until it expires (60 minutes by default). Use it to preview drafts in a separate front end.

## Headless mode

With headless mode on, Qalam stops serving the public theme. Visitors are redirected to the front end address set in API settings, keeping the same path, or get a short 404 page if none is set. The dashboard, the API and plugin routes keep working.

## Webhooks

**API → Webhooks** sends signed JSON to your URLs when something happens.

Core events: `post.published`, `post.updated`, `post.deleted`, `media.uploaded`, `form.submitted` (from the Forms plugin). Plugins add more with the `api.webhook_events` filter and send them with `App\Api\Webhooks\Webhooks::dispatch($event, $data)`.

Each request carries:

```http
X-Qalam-Event: post.published
X-Qalam-Delivery: 2b9c…   (unique id)
X-Qalam-Timestamp: 1765270000
X-Qalam-Signature: sha256=<hex HMAC-SHA256 of "timestamp.body" with the webhook secret>
```

Check the signature and reject old timestamps:

```php
$expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
hash_equals($expected, $signature);
```

Deliveries go through the database queue, which Qalam's scheduler (`schedule:run` from cron) already works through every minute, so no extra worker is needed on shared hosting. A failed delivery is retried 4 more times (after 1 minute, 5 minutes, 30 minutes and 2 hours). The webhooks page shows the last 200 deliveries of each webhook and can send one again. Addresses on private or local networks are refused unless `QALAM_WEBHOOKS_ALLOW_PRIVATE=true`.

## Plugin endpoints

A plugin can ship `api.php`. Its routes are mounted at `/api/v1/plugins/{slug}/…` with the API middleware (JSON errors, language, rate limits) and named `api.plugins.{slug}.…`:

```php
use Illuminate\Support\Facades\Route;

Route::get('stats', fn () => ['data' => ['visits' => 10]])->name('stats');
Route::post('sync', SyncController::class)->middleware(['auth:sanctum', 'ability:content:write']);
```

Every core resource passes through the filter `api.response.{resource}` (`post`, `page`, `category`, `tag`, `media`, `user`, `menu`, `revision`) with `(array $data, Model $model, Request $request)`, so plugins can add fields.
