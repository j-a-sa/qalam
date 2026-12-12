---
title: "Search"
description: "How site search works: engines, Arabic normalization and stemming, ranking, filters, rebuilding the index, and the hooks to extend it."
lang: en
dir: ltr
slug: search
order: 47
---

# Search

Site search understands Arabic: it ignores diacritics and spelling variants, matches words with or without common prefixes and suffixes, forgives small typos, ranks the best matches first, highlights the words it found and suggests a correction when nothing matches. It runs on shared hosting with no extra service, and can use Meilisearch when you have one.

## Engines

| Engine | Needs | Notes |
|---|---|---|
| TNTSearch | the `pdo_sqlite` PHP extension | Built in. The index is a file in `storage/app/search`. |
| Meilisearch | a Meilisearch server | Fastest on large sites. See `docker/README.md`. |
| Database | nothing | Always available, and used while another engine's index is being built or is unreachable. On MySQL and MariaDB it uses a FULLTEXT index for words of three letters or more. |

**System → Content model → Search** picks the engine. **Automatic** uses Meilisearch when an address is set, then TNTSearch when SQLite is available, then the database. The same page shows the index state, the number of indexed posts and known words, and rebuilds the index.

The environment can fix the choice, and then the page shows it read-only:

| Variable | What it does |
|---|---|
| `QALAM_SEARCH_ENGINE` | `tntsearch`, `meilisearch` or `database` |
| `MEILISEARCH_HOST`, `MEILISEARCH_KEY` | Meilisearch address and key. A key entered on the page is stored encrypted. |
| `QALAM_SEARCH_PATH` | Folder of the TNTSearch index (default `storage/app/search`) |

## Arabic text

Every engine indexes the same analyzed text, so results don't change when you switch engines:

- **Normalization:** diacritics, tatweel and invisible direction marks are removed; أ إ آ ٱ become ا, ة becomes ه, ى becomes ي, Persian and Urdu letter forms become their Arabic forms, and Arabic-Indic digits become 0–9.
- **Light stemming:** one prefix (ال وال بال كال فال لل) and one suffix (ات ون ين ها هم) are removed while at least three letters remain. A leading و is removed only together with ال, and words starting with و are also indexed without it, so a search for كتب also finds وكتب.
- **Typos:** with TNTSearch and Meilisearch, a word of four to six letters may have one typo, and a word of seven or more two. With every engine, a search that finds nothing because of a typo offers a corrected search ("Did you mean").
- **Prefixes:** words of three letters or more also match longer words that start with them.

## Ranking

Results are ordered by a score made of:

| Part | Weight |
|---|---|
| Coverage (how many of the searched words the post contains) | 4 |
| Title | 3 |
| Excerpt | 1.5 |
| Tags | 1 |
| Content | 1 |
| Recency (fades over a year) | 0.5 |

When some posts contain every searched word, only those are shown. Change the weights with the `search.ranking.weights` filter.

## Filters and the theme

The search page accepts `type`, `category`, `from` and `to` (dates as `YYYY-MM-DD`) in the address, for example `/search?q=مؤتمر&category=news&from=2026-01-01`. On a multilingual site results are limited to the current language.

The default theme shows these as a **Narrow results** form (`partials/search-filters.twig`). Search templates also get:

| Variable | Contents |
|---|---|
| `search.filters` | `type`, `category`, `from`, `to`, `active`, plus `types` and `categories` lists of `{value, label, selected}` |
| `search.suggestion` | `{query, url}` when a corrected search finds posts, otherwise `null` |
| `post.snippet` | The matching passage with the found words in `<mark>`. It is escaped HTML, so print it with `raw`. |

## Members-only content

The `frontend.search_query` filter runs on every search, whatever the engine, after the candidates are found and before ranking. Plugins that hide posts (memberships, for example) narrow the query there, so hidden posts never appear in results or suggestions. If a listener throws, search finds nothing.

## Keeping the index up to date

Saving, publishing, trashing or deleting a post updates the index. When the scheduler runs, this happens on the queue; without it, during the save.

A full rebuild is needed after changing the engine or after an upgrade that changes the analyzer. It runs in batches so it fits shared-hosting time limits:

- **Rebuild index** on the Search page runs batches while the page is open.
- The scheduler continues an unfinished rebuild every minute, and starts one when the index is missing.
- `php artisan qalam:search:reindex` rebuilds everything at once. `--fresh` starts over.

Search keeps working during a rebuild: it uses the database until the new index is complete.

## Dashboard and API

The dashboard search box and the title search in post lists use the same analyzer, so Arabic spelling variants and word forms find posts there too, including drafts. The REST API's `?search=` does the same and orders results by relevance unless you pass `sort`.

## Hooks

| Hook | Type | Use it to |
|---|---|---|
| `search.engine` | filter | Force an engine |
| `search.post_types` | filter | Add or remove searchable types |
| `search.post.indexable` | filter | Keep a post out of the index |
| `search.document` | filter | Add text to a post's index entry |
| `search.ranking.weights` | filter | Change the ranking weights |
| `search.reindex.started`, `search.reindex.finished` | action | React to a full rebuild |
| `display.search.filters` | filter | Change the filters given to the theme |
| `display.search.context` | filter | Add variables to the search template |
| `frontend.search_query` | filter | Restrict which posts can be found |

See the [hooks reference](hooks.md) for arguments.
