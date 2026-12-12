---
title: "Languages"
description: "Running a site in several languages: translated site details, linked categories and tags, hreflang and the sitemap, and numbers, money and dates in each language."
lang: en
dir: ltr
slug: languages
order: 29
---

# Languages

Turn on more than one language under **Settings → Languages**. The default language is served at the site root and every other language under its own prefix, such as `/en`.

## Site details in each language

**Site name, tagline, description and footer in each language** sets, for each language:

| Field | Used for | Falls back to |
|---|---|---|
| Site name | Browser title, `og:site_name`, the feed, themes (`site.title`) | Settings → General → Site name |
| Tagline | Themes (`site.tagline`) | Settings → General → Tagline |
| Site description | `<meta name="description">` on pages without their own, the feed description, themes (`site.description`) | Settings → SEO → meta description, then the tagline |
| Footer text | Themes (`site.footer`) | Settings → General → Footer text |

The `site.identity` filter receives all four values and the language, so a plugin can change them. In Twig, `setting('general.footer_text')` and the other three settings also return the value for the page language.

## Linking posts, categories and tags

Posts and pages are linked from **Translations** or the **Translate** action. Categories and tags have a **Translation of** field on a multilingual site: pick the same term in another language. A group holds one term per language.

## hreflang and the sitemap

Every indexable page lists its versions with `<link rel="alternate" hreflang="…">`, plus `x-default` for the default language:

- a post, page, category or tag lists its linked versions, and nothing when it has none;
- the home page and other archives list the same address in every language;
- pages marked `noindex` (search results, not found) list nothing.

`/sitemap.xml` carries the same links as `<xhtml:link rel="alternate">` for posts, pages, categories, tags and the home page. A plugin that adds entries with the `sitemap.urls` filter can give each one an `alternates` array of language code => address.

## Numbers, money and dates

These Twig filters write values the way the page language writes them, with the digits chosen in Settings → Date & time (Western or Arabic-Indic):

| Filter | Example | Output in English |
|---|---|---|
| `number(decimals)` | `1234.5\|number(1)` | 1,234.5 |
| `currency(code)` | `99\|currency('USD')` | $99.00 |
| `percent(decimals)` | `0.25\|percent` | 25% |
| `local_date(pattern)` | `post.published_at\|local_date('d MMMM y')` | 5 March 2026 |

On an Arabic page the same filters use Arabic separators, currency names and month names, and Arabic-Indic digits when the site uses them. `currency` takes a three-letter ISO code (SAR when left out). `local_date` takes an [ICU pattern](https://unicode-org.github.io/icu/userguide/format_parse/datetime/) and always uses the Gregorian calendar; use `qalam_date` for the site's calendar (Hijri or Gregorian). PHP code can call the same functions on `App\Support\LocaleFormat`.
