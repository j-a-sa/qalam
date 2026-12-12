# Performance and caching

Qalam is fast without settings: pages are cached, images are sized and converted on upload, and theme files are minified when a theme is published. This page explains each layer and how to measure it.

## Page cache

Visitors who are not signed in get pages from `storage/framework/page-cache`, served by `public/index.php` before Laravel starts.

- Every page is stored as plain HTML, brotli (when the `brotli` extension is loaded) and gzip. The visitor gets the best copy their browser accepts, with `ETag`, `Last-Modified`, `Vary: Accept-Encoding` and `304 Not Modified` answers.
- A copy is fresh for one hour. For up to a day after that, on PHP-FPM and LiteSpeed, the old copy is sent at once (`X-Qalam-Cache: STALE`) and a new one is rendered after the response, so no visitor waits for the render.
- The cache is skipped only for the `qalam_auth` cookie (set while someone is signed in), the `qalam_nocache` cookie (set for a minute after a form shows a message), the theme preview cookie and `remember_*` cookies. A plain session cookie no longer turns the cache off.
- Saving, publishing or deleting a post empties the cache and queues only the pages that show it: the post, the home page, its categories and tags, the posts page and its parent. The scheduler renders up to 20 of them a minute, so they are cached before visitors ask. Plugins add addresses with the `page_cache.warm_urls` filter.

`Cache-Control` stays `no-cache` for browsers and CDNs, so a CDN never serves a cached page to someone who is signed in.

## Object cache

Settings, menus, categories and tags, theme fragments and other built documents are kept in an object cache that Qalam picks by itself:

| Driver | Used when |
|---|---|
| Redis | the `redis` extension is loaded and `REDIS_HOST` is set |
| APCu | the `apcu` extension is enabled (not on the command line) |
| Files | otherwise, in `storage/framework/cache/objects` |

`QALAM_OBJECT_CACHE` forces `redis`, `apcu` or `file`. Entries are grouped, and each change retires only its group: saving a menu retires menus, saving a category retires terms, and any content change retires menus, terms, fragments and documents together with the page cache. Settings are retired only when settings are saved. **Maintenance & Tools → Clear caches** and `qalam:cache:flush` retire every group. If the store stops answering, values are built without it and the site keeps working. `qalam:doctor` shows the driver in use.

### Fragments in themes

Wrap expensive parts of a template in `{% cache %}`:

```twig
{% cache 'sidebar' 1800 %}
    {{ partial('popular-posts') }}
{% endcache %}
```

The second argument is the lifetime in seconds (default 3600, at most 86400). Each fragment is kept per name, language and host, is only shared between visitors who are not signed in, and is retired whenever content changes.

## Images

When an image is uploaded Qalam makes its sizes (`thumbnail`, `medium`, `large`) and a modern copy of the original and of every size: AVIF when GD or Imagick can write it, otherwise WebP. A copy is kept only when it is smaller than the file it stands for. Images over 8 megapixels are processed on the queue when the site runs a real queue, so the upload returns at once.

On the site every uploaded image gets:

- a `<picture>` with the AVIF or WebP `srcset` first and the original format as the fallback;
- `srcset` and `sizes`, so phones download the 768-pixel copy;
- `width` and `height`, so nothing moves while it loads;
- `decoding="async"` and `loading="lazy"`, except the page's main image, which gets `fetchpriority="high"` and is preloaded in the head.

The main image is the featured image of a post or page, the first card of a listing, or the first image in the content when there is no featured image. Themes build this markup with `image()`:

```twig
{{ image(post.featured_image, {size: 'medium', sizes: '(max-width: 700px) 100vw, 400px', priority: loop.first}) }}
```

`qalam:media:optimize` queues the images that have no modern copy yet (`--all` remakes every image). The `media.image.modern_format` filter picks another format or turns the copies off.

## Theme files

When a theme is activated, installed or updated, Qalam writes a minified copy of every CSS and JS file next to it (`style.min.css`) and `asset()` serves that copy. A theme can join several files into one in `theme.json`:

```json
"bundles": {
    "site.css": ["base.css", "blog.css"],
    "site.js": ["menu.js", "gallery.js"]
}
```

`{{ stylesheet('site.css') }}` adds the stylesheet and preloads it. When the theme ships `assets/critical.css`, its rules are inlined in the head and the full stylesheet is loaded at the end of the body, so the first screen paints without waiting for it. Keep `critical.css` small (it is ignored over 50 KB).

Fonts are self-hosted with `font-display: swap`, and the body font's regular weight is preloaded.

### Preloads and 103 Early Hints

The page's preloads (the stylesheet, the body font, the main image) are also sent as a `Link` header. Servers and CDNs that turn `Link` headers into 103 Early Hints, such as Cloudflare, send them before the page, so the browser starts downloading while PHP is still rendering. Plugins can change the list with the `theme.preloads` filter.

## After updates and plugin changes

In production, after a Qalam update or a plugin install, update, activation, deactivation or removal, Qalam runs `config:cache`, `route:cache`, `view:cache` and `event:cache`, then resets OPcache. A step that fails is undone with its clear command. Qalam then starts a fresh process from the new caches; if that fails, every cache it just made is cleared, leaving the site as it was. Run it by hand with `qalam:optimize`, or turn it off with `QALAM_AUTO_OPTIMIZE=false`.

## Docker

The image includes the `redis` and `apcu` extensions and GD with AVIF. Start Redis with the `cache` profile and point Qalam at it in `docker/.env`:

```
QALAM_REDIS_HOST=redis
```

```
docker compose -f docker/compose.yaml --env-file docker/.env --profile cache up -d
```

`QALAM_OPCACHE_PRELOAD=1` preloads Laravel, Symfony and Twig into OPcache when PHP starts. Preloaded classes stay in memory until PHP restarts, so restart the container after an in-app update. `qalam:doctor` and the Updates page warn while preloading is on.

## Measuring

`qalam:benchmark` measures the home page, the newest post, a page, a category, search, the feed and the sitemap. For each it records the response time, the memory used and the number of database queries in three modes: with no caches (cold), with warm object caches (warm) and from the page cache (cached).

```
php artisan qalam:benchmark --runs=10
php artisan qalam:benchmark --path=/about --path=/blog/hello
php artisan qalam:benchmark --compare=1.0.0
```

Results are saved as JSON in `storage/app/qalam/benchmarks`, one file per run, and each run is compared with the newest run of another version. Run it on the same server with the same content to compare versions fairly.
