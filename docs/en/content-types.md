---
title: "Content types and custom fields"
description: "Register content types from code, add field groups, use field values in themes, the API and search, and change permalinks."
lang: en
dir: ltr
slug: content-types
order: 45
---

# Content types and custom fields

Qalam has two built-in types: posts and pages. Site owners can add more types, and field groups that attach extra fields to any type.

## Adding a type in the admin

Go to **System → Content model → Content types**, give the type a slug such as `projects`, Arabic and English names, an icon and the editor parts it uses. Entries of the type are listed in the **Content** group of the menu, under the type's plural name. An archive lives at `/projects` and each entry at `/projects/{slug}`.

## Registering a type from a plugin

Call `ContentTypes::register()` from your plugin's `register()` method:

```php
use App\Content\ContentTypes;

public function register(): void
{
    ContentTypes::register('books', [
        'name' => ['ar' => 'كتاب', 'en' => 'Book'],
        'plural' => ['ar' => 'الكتب', 'en' => 'Books'],
        'description' => ['ar' => 'مكتبة الموقع', 'en' => 'The site library'],
        'icon' => 'heroicon-o-book-open',
        'supports' => ['editor', 'excerpt', 'thumbnail', 'revisions'],
        'has_archive' => true,
        'per_page' => 12,
        'templates' => ['library'],
    ]);
}
```

| Option | Meaning |
|---|---|
| `name`, `plural`, `description` | A string, or `['ar' => ..., 'en' => ...]` |
| `icon` | A Heroicon name |
| `supports` | Any of `editor`, `excerpt`, `thumbnail`, `categories`, `tags`, `revisions`. Defaults to `editor`, `excerpt`, `thumbnail`, `revisions` |
| `has_archive` | Whether `/{slug}` lists the entries. Default `true` |
| `per_page` | Entries per archive page, 1 to 100. Default 12 |
| `sort` | Order in admin menus |
| `templates` | Extra template names tried first: `single-library.twig` and `archive-library.twig` in this example |

Slugs are 2 to 30 lowercase letters, numbers and dashes, starting with a letter. `post`, `page`, `author` and other reserved words throw an `InvalidArgumentException`. If the site owner already created a type with the same slug, theirs wins. `ContentTypes::unregister('books')` removes a registered type; its entries stay in the database.

## Templates

A single entry uses the first template found from `single-{type}.twig`, `single.twig`, `index.twig`. An archive uses `archive-{type}.twig`, `archive.twig`, `index.twig`. Both get a `post_type` variable with `name`, `singular`, `slug`, `description`, `icon` and `url`.

## Custom fields

**System → Content model → Custom fields** attaches fields to posts, pages, any content type, or the site options page. The field types are text, textarea, rich text, number, URL, link, email, date, time, select, checkbox, image, gallery, file, color, repeater, relationship, flexible content and map.

Date fields store `YYYY-MM-DD`. Their **Calendar** option shows the date as Gregorian, Hijri (Umm al-Qura), or whatever the site date setting says.

## Using field values

In Twig, field values are on `post.fields`, and site options on `options`:

```twig
<p>{{ post.fields.writer }}</p>
<time datetime="{{ post.fields.written }}">{{ post.fields.written_label }}</time>
{% for row in post.fields.chapters %}<li>{{ row.title }}</li>{% endfor %}
<footer>{{ options.phone }}</footer>
```

Select and date fields also get `{name}_label`: the option label, or the formatted date.

In the API, every single post, page and entry has a `fields` object. Lists include it with `?include=fields`. `GET /api/v1/types` describes every type and its fields, and `/api/v1/content/{type}` lists, shows, creates, updates and deletes entries with the same parameters as `/api/v1/posts`.

Text from fields is added to the site search, so searching for a value finds the entry.

## Permalinks

**System → Content model → Permalinks** changes the first part of addresses: `blog` for posts, `category`, `tag`, `author`, and each content type's slug. After a change, the old address answers with a `301` redirect to the new one, so links and search rankings keep working. Changes made in a row keep redirecting to the current address. A base can't be a reserved word such as `admin` or `api`, and two bases can't be the same.

## Hooks

Content hooks follow `domain.entity.event`: for example `content.post.created`, `content.post.publishing`, `content.fields.saved`, `display.post.title` and `query.archive.posts`. See the [hooks reference](hooks.md) for the full list.
