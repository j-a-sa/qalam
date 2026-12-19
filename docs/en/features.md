---
title: "Qalam 1.0 features"
description: "Everything Qalam 1.0 does: the core, the features that ship with it, and the plugins and themes in Qalam Market."
lang: en
dir: ltr
slug: features
order: 5
---

# Qalam 1.0 features

Qalam is a content management system built on Laravel for sites in Arabic and English. This page lists what version 1.0 does. Items marked with a feature name in brackets come from a feature that ships with Qalam and can be turned off under **Built-in features**. Everything else is part of the core.

## Writing and editing

- A rich editor with headings, lists, quotes, code, tables, collapsible sections, columns, file attachments, links and highlights.
- Blocks from plugins, grouped in a block picker (layout, marketing, social proof, media, forms, commerce and more).
- Drafts, private posts, scheduled publishing and publishing rights split between "own posts" and "any post".
- Revisions on every change with restore, autosave with restore or discard, trash with restore, and duplicating a post as a draft.
- Text direction and language per post, excerpt, featured image, and tags created from the post form.
- A default category for posts saved without one.
- Per-post SEO title, description, share image and "hide from search engines".
- Per-post code for the page head and the end of the body, for roles allowed to edit code.
- Arabic letters in addresses, with an address generated from the title when left empty.
- A content analysis panel with a focus keyphrase, SEO and readability scores, and a warning when two posts use the same keyphrase (SEO).

## Content types, fields and menus

- Posts and pages, plus content types you create in the dashboard, each with its own archive, address and templates.
- Custom taxonomies (for example City), nested categories and tags.
- Field groups for posts, pages, any content type or a site options page, with 19 field types: text, rich text, number, link, email, date, time, list, yes/no, image, gallery, file, color, repeating rows, linked posts, flexible content, map location and more.
- Required fields, help text, layout, conditions, and automatic display on the site without editing the theme.
- Date fields shown as Gregorian or Hijri (Umm al-Qura).
- Field values in theme templates, the API and site search.
- Editable address bases for the blog, categories, tags, authors and each type, with 301 redirects from the old addresses.
- Menus with nested items in the header and footer.
- A home page that shows the latest posts or a chosen page, and related posts under each post.

## Media

- A media library with folders and subfolders, filters and bulk moving.
- Alt text and captions in Arabic and English.
- Thumbnail, medium and large sizes on upload, set in Settings > Media, with an AVIF or WebP copy kept when it is smaller, and a tool that remakes the sizes of existing images.
- Responsive images with `srcset`, sizes, lazy loading and priority loading for the main image.
- Upload checks by real file type, SVG cleaning, and a rule that stops scripts from running in the uploads folder.
- Resizing of large originals, quality settings and bulk optimization of existing images (Image Optimizer).

## Languages, Arabic and dates

- Several site languages, the main one at the root and the others under a prefix such as `/en`.
- A language switcher in the header, footer or as a floating button, an "also available in" notice, and a language suggestion bar that keeps page caching working.
- Site name, tagline, description and footer text per language.
- A translations screen to link posts, pages, categories and tags across languages or create a linked draft.
- `hreflang` tags and language alternates in the sitemap.
- Gregorian, Hijri (Umm al-Qura) or both, date format presets, 12 or 24-hour time, and Arabic-Indic or Western digits.
- An interface texts editor that changes any text of the site, the dashboard or a plugin per language, and keeps your changes through updates.
- Dashboard language per user, with the dashboard and the default theme working right to left and left to right.

## Search

- Search that understands Arabic: it ignores diacritics and tatweel, unifies letter forms, and handles Persian letters and Arabic-Indic digits.
- Light Arabic stemming, prefix matching, typo tolerance and "did you mean" suggestions.
- Ranking by title, excerpt, tags, content and recency, with highlighted snippets.
- A built-in search index, Meilisearch, or the database's full-text search, picked automatically.
- Filters by type, category and date, limited to the visitor's language.
- One search for the site, the dashboard and the API.

## Themes and design

- The Qalam Default theme for blogs and pages, with archive, search, 404, full-width and landing templates.
- A theme customizer for colors, fonts and theme options, with a visitor dark mode that follows the device.
- Self-hosted Arabic fonts (IBM Plex Sans Arabic, Tajawal, Cairo, Almarai, Noto Kufi Arabic, Readex Pro), with no outside font service.
- Theme upload, child themes, and Twig templates that run in a sandbox with no PHP or file access.
- Minified and bundled theme files, inlined critical CSS, preload headers and fragment caching.
- Draft previews by signed link and an RSS feed per language.

## Plugins and Qalam Market

- Upload, activate, deactivate, remove and roll back plugins, each with its own settings screen.
- A **Built-in features** page to turn the features that ship with Qalam on and off.
- Safe mode: a plugin that fails is turned off automatically, and its error is shown with the file and line.
- Plugin dependencies and declared permissions, shown before install or update.
- Qalam Market inside the dashboard: search, details, install, update one or all.
- Signed packages (Ed25519), with an explicit confirmation for unsigned ones.
- Up to five extra market sources, such as a private company repository.
- The site keeps working when the market cannot be reached.
- Automatic rollback of a plugin update when the health check after it fails.

## Users and security

- Users with author pages, and Administrator, Editor, Author and Contributor roles.
- Optional public sign-up: new accounts confirm their email and get the role you choose, never one that can run the site.
- A site administration email for notices, a privacy policy page linked from the footer, sign-up, comment and cookie forms, and a Personal data tool that exports or erases what core and the plugins store about an email address.
- A roles and permissions editor with detailed permissions.
- Two-factor sign-in with an authenticator app, required per role if you choose.
- Passkeys (fingerprint, face or security key) and one-time recovery codes.
- Known devices, active sessions, "sign out everywhere else", and an email on sign-in from a new device.
- Sign-in throttling with growing lockouts, a minimum password length, and an optional check against leaked passwords.
- HTTPS, HSTS, frame, permissions and Content Security Policy settings, with a list of policy reports.
- An audit log of sign-ins, content, settings, users, plugins, themes, API writes and command-line runs.
- A nightly check of core files against the signed release checksums, and a scan of the uploads folder.
- A web firewall, IP and country blocking, a hidden sign-in address, live traffic, a malware scan and a plugin and theme file check (Security).
- A cookie consent banner that blocks trackers until the visitor agrees, with Google Consent Mode v2, a cookie scan and a privacy policy draft (Cookie Consent).

## Speed

- A page cache served before Laravel starts, with brotli and gzip, `304` answers and refresh in the background.
- Targeted cache clearing when content changes, and pre-warming of the affected pages.
- An object cache that uses Redis, APCu or files, whichever is available.
- Automatic cache rebuilds after updates and plugin changes.
- Cache tools, Cloudflare purging, a CDN for uploads and assets, HTML minification and database cleanup (Cache).

## SEO and sharing

- Titles, descriptions, canonical links, Open Graph and Twitter cards on every page.
- A sitemap with language alternates, and a generated `robots.txt`.
- An RSS feed with the number of items you choose, as excerpts or full text.
- Structured data (Schema) for the site, posts, pages, authors, the business and breadcrumbs (SEO).
- A redirect manager (301, 302, 410) with CSV import and export in the Yoast, Rank Math and Redirection formats, and automatic redirects when a post's address changes (SEO).
- A 404 monitor and verification codes for Google, Bing and Yandex (SEO).
- `llms.txt`, a Markdown copy of each post, and control over AI search and training crawlers (SEO).
- Share buttons with no outside scripts, and automatic posting of new posts to Telegram, X, Bluesky, Mastodon or a webhook (Social Share).

## Backups, updates and site health

- Backups now, on a schedule, or before every update, with database, uploads and optionally plugins and themes.
- Copies to FTP, SFTP or S3-compatible storage, and to Google Drive, Dropbox or OneDrive (Backup).
- Restore with a safety backup first, signed backups, and a "move this site" package that rewrites links to the new address.
- One-click core updates with a signature check, a backup, a health check after the update and automatic rollback.
- Automatic installation of security releases, within an update window you choose.
- Maintenance and coming-soon mode with a countdown, allowed IPs and a private preview link.
- A site health page, a system information page with a support report, and a `/qalam-health` endpoint for monitoring.
- Tools that work on shared hosting: clear caches, rebuild the sitemap, replace a URL (with a dry run first), export and import the site, and change the domain.
- SMTP or server mail, with provider presets, a test email, a log of sent emails, and sending through Gmail or Microsoft 365 (SMTP).

## API and headless sites

- A REST API for posts, pages, content types, categories, tags, media, menus, users and settings.
- Pagination, sorting, Arabic search, filters and selected fields.
- Revisions, autosave and draft preview links through the API.
- API tokens with abilities and expiry, revoked when the user's password changes.
- CORS, rate limits, and a headless mode that sends visitors to an outside front end.
- Signed webhooks with retries and a delivery log.
- OpenAPI 3.1 documentation at `/api/docs` for administrators.

## Installing and moving

- A web installer that needs no license key.
- Runs on shared cPanel hosting with one cron job, with no Redis, Node or root access needed.
- An official Docker image with a built-in scheduler and health check.
- Full site export to an open ZIP of JSONL files and media, and import that remaps IDs and rewrites links.
- Moving from WordPress or Blogger with Qalam Import from the market.

## For businesses

- One customers list of everyone who ordered, booked, subscribed or wrote in, with CSV export (filled by market plugins).
- Seven ready-made sites (store, clinic, company, education, news, restaurant and charity) with a theme, plugins and sample content.
- VAT, ZATCA QR codes, amounts in words in Arabic and English, and Arabic PDFs for plugins that issue documents.

## For developers

- Actions and filters named `domain.entity.event`, a [hooks reference](hooks.md), and a debug panel that shows each hook's calls and time per plugin.
- A plugin API for settings, admin pages, editor blocks, theme parts, routes, scheduled tasks and migrations.
- `qalam:` commands for diagnostics, plugins, themes, updates, export and import, search, media, cache and users. See the [command-line reference](cli.md).
- `qalam:make:plugin` and `qalam:make:theme` scaffolds, with tests for plugins.

## Plugins in Qalam Market

All free, each at version 1.0.0.

| Plugin | What it does |
|---|---|
| Ads | Banner ads with rotation, scheduling and stats, plus Google AdSense |
| AI Assistant | Claude in the dashboard: drafts, proofreading, SEO text, translation, alt text, and an agent that changes settings once you approve |
| Analytics | Google Analytics 4, Tag Manager and social pixels that respect consent, and a Search Console and speed dashboard |
| Bookings | Appointments and event registration with hours, capacity, reminders and calendar files |
| Captcha | Turnstile, reCAPTCHA, hCaptcha, or Qalam's own captcha that needs no outside service |
| Chat | A chat widget that answers from your content and FAQ, with or without AI, and hands over to your team |
| Comments | Threaded comments with moderation, spam protection and email alerts |
| Company Profile | A company profile book built from your site, readable as a flip book and downloadable as PDF |
| Downloads | Files with protected links, counts, categories, and members-only or password access |
| Forms | A form builder with saved submissions, email alerts and spam protection |
| Gallery | Galleries with a lightbox, sliders, before and after images, and light YouTube and Vimeo embeds |
| Import | Posts, pages, categories, images and comments from WordPress or Blogger, with redirects for old links |
| Invoice | Bilingual invoices, ZATCA e-invoicing phase 1 and phase 2, credit and debit notes, print and PDF |
| Listings | Properties, cars or any offers with price, area, city, map, search and filters |
| Memberships | Member accounts, plans, and members-only posts or sections |
| Newsletter | Double opt-in signups, subscribers, campaigns and email series sent in batches, with Mailchimp sync |
| Notify | SMS, WhatsApp Business and email messages for bookings, forms, members, orders and new posts |
| Payments | Card payments (mada, Visa, Mastercard) for the store through Moyasar, HyperPay, Tap or Geidea |
| Popups | Popups and banners triggered by time, scroll or exit intent, with stats |
| Portfolio | Projects with filterable categories and a page per project |
| Prayer Times | Umm al-Qura prayer times for Saudi cities with the Hijri date and a countdown |
| Quotations | Bilingual price quotations with a catalogue, VAT, PDF and email |
| Business | Your legal name, registration and tax numbers and address in the footer, a card and invoices |
| Page Sections | Landing pages in the editor: 28 section types, ready-made templates, saved sections, and blocks shown by device, language, date or audience |
| Social Login | Sign in with Google, Microsoft or Apple for members and matching admins |
| Store | Products, cart, orders and coupons with a simplified tax invoice, paid by bank transfer or cash on delivery |
| Testimonials | Client testimonials with ratings and photos, and a client logo wall |

## Themes in Qalam Market

All free, each at version 1.0.0.

| Theme | For |
|---|---|
| Aqar | Real estate offices and developers |
| Ataa | Charities, non-profits and mosques |
| Baraem | Schools and kindergartens |
| Binaa | Contractors and maintenance companies |
| Hibr | Writers and personal blogs |
| Jamal | Salons, beauty centers and spas |
| Lamsa | Portfolios and creative agencies |
| Maarid | Car showrooms and rental companies |
| Maarifa | Institutes and training centers |
| Manara | Mosques and Quran circles |
| Mawaid | Restaurants and cafes |
| Mizan | Law, consulting and accounting firms |
| Multaqa | Conferences and events |
| Nuzul | Hotels, chalets and rest houses |
| Rasmi | Government bodies and associations |
| Safha | One-page landing sites for a product or campaign |
| Sahifa | News sites and magazines |
| Sarh | Companies and consultancies |
| Shifa | Clinics and health centers |
| Souq | Stores and brands |
| Wajha | Companies and services |
