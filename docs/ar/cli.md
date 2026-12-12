---
title: "مرجع سطر الأوامر"
description: "كل أوامر Artisan التي تبدأ بـ qalam: وخياراتها."
lang: ar
dir: rtl
slug: cli
order: 70
generated: true
---

# مرجع سطر الأوامر

شغّل الأوامر من مجلد الموقع بـ php artisan. تقبل الأوامر الخيار ‎--json (نتيجة JSON للسكربتات: ok وmessage وdata) والخيار ‎--lang=ar أو ‎--lang=en للغة الرسائل، ما لم يذكر قسم الأمر غير ذلك. ينتهي الأمر بالرمز 0 عند النجاح و1 عند الفشل.

## `qalam:benchmark`

Measure response time, memory and queries of the main pages with and without caches

```
php artisan qalam:benchmark [--runs=] [--path=] [--compare=] [--no-save]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `--runs=` | خيار | Measurements per page and mode (the median is kept) |
| `--path=` | خيار | Measure these addresses instead of the default pages |
| `--compare=` | خيار | A saved version to compare with (default: the newest other one) |
| `--no-save` | خيار | Do not save the results |

## `qalam:cache:flush`

يمسح كاش الصفحات والتطبيق والعروض والمسارات والإعدادات.

```
php artisan qalam:cache:flush
```

## `qalam:cache:warm`

يزور كل عناوين خريطة الموقع لتُحفظ الصفحات في الكاش قبل وصول الزوار.

```
php artisan qalam:cache:warm [--limit=]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `--limit=` | خيار | The most addresses to visit |

## `qalam:change-domain`

ينقل الموقع إلى نطاق جديد: يحدّث APP_URL ويمسح الكاش ويعيد كتابة الروابط المحفوظة.

لا يقبل هذا الأمر ‎--json ولا ‎--lang.

```
php artisan qalam:change-domain <url> [--dry-run]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `url` | معامل إلزامي | The new site address, e.g. https://example.com |
| `--dry-run` | خيار | Show what would change without changing anything |

## `qalam:demo`

يملأ الموقع بمحتوى تجريبي عربي وإنجليزي، أو يعيد ضبط الموقع التجريبي العام.

لا يقبل هذا الأمر ‎--json ولا ‎--lang.

```
php artisan qalam:demo [--reset] [--rebuild] [--snapshot] [--kit=] [--market] [--switch-kit] [--force]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `--reset` | خيار | Undo visitor changes: restore the demo snapshot if there is one, otherwise delete all content, media, menus and non-admin users and seed again |
| `--rebuild` | خيار | Delete all content and seed again with the default theme, ignoring any snapshot |
| `--snapshot` | خيار | Save the current site (database, plugins, themes, uploads) as the state --reset returns to |
| `--kit=` | خيار | After seeding, turn the site into a site kit from resources/kits (store, clinic…) |
| `--market` | خيار | Install a kit's missing plugins and theme from the market |
| `--switch-kit` | خيار | Public demo: if a visitor asked for a site kit, reset to the snapshot and apply it |
| `--force` | خيار | Run without confirmation |

## `qalam:docs:build`

يولّد مرجعي الخطافات وسطر الأوامر في مجلد docs/.

```
php artisan qalam:docs:build [--check]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `--check` | خيار | Only report generated files that are out of date |

## `qalam:doctor`

يفحص الخادم والإعدادات والمجدول والطابور والكاش والتحديثات والإضافات، ويقدّم النصائح.

```
php artisan qalam:doctor
```

## `qalam:export`

يصدّر كل المحتوى والمستخدمين (بدون كلمات المرور) والإعدادات والوسائط إلى ملف ZIP بصيغة قلم المفتوحة.

```
php artisan qalam:export [--output=]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `--output=` | خيار | Copy the ZIP to this path |

## `qalam:hooks:list`

يعرض كل خطاف مع معاملاته ومكان إطلاقه وعدد مستمعيه.

```
php artisan qalam:hooks:list [--source=] [--search=]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `--source=` | خيار | core, plugins, or a plugin slug |
| `--search=` | خيار | Only hooks whose name contains this text |

## `qalam:import`

يستورد ملف ZIP صدّره qalam:export إلى هذا الموقع، ويُبقي ما هو موجود فيه.

```
php artisan qalam:import <file> [--no-users] [--no-settings] [--user=]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `file` | معامل إلزامي | The export ZIP |
| `--no-users` | خيار | Do not create users that are not on this site |
| `--no-settings` | خيار | Keep this site's settings |
| `--user=` | خيار | Email of the author for content whose author is not imported |

## `qalam:install`

يثبّت قلم دون معالج المتصفح (لأتمتة الاستضافة).

لا يقبل هذا الأمر ‎--json ولا ‎--lang.

```
php artisan qalam:install [--db-driver=] [--db-host=] [--db-port=] [--db-name=] [--db-user=] [--db-password=] [--url=] [--title=] [--locale=] [--admin-name=] [--admin-email=] [--admin-password=]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `--db-driver=` | خيار | mysql or sqlite |
| `--db-host=` | خيار |  |
| `--db-port=` | خيار |  |
| `--db-name=` | خيار | Database name (or the SQLite file name) |
| `--db-user=` | خيار |  |
| `--db-password=` | خيار | Prefer the QALAM_INSTALL_DB_PASSWORD environment variable |
| `--url=` | خيار | Full site address, for example https://example.com |
| `--title=` | خيار | Site name |
| `--locale=` | خيار | Default language |
| `--admin-name=` | خيار |  |
| `--admin-email=` | خيار |  |
| `--admin-password=` | خيار | Prefer the QALAM_INSTALL_ADMIN_PASSWORD environment variable |

## `qalam:integrity`

يقارن ملفات النواة بالبصمات الموقّعة للإصدار، ويبحث عن سكربتات في مجلدات الرفع.

```
php artisan qalam:integrity
```

## `qalam:make:plugin`

ينشئ إضافة جديدة فيها ملف التعريف وخطافات ومسار وترحيل وصفحة إعدادات وترجمات واختبار.

```
php artisan qalam:make:plugin <slug> [--name=] [--author=] [--force]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `slug` | معامل إلزامي | Lowercase letters, digits and dashes |
| `--name=` | خيار | Display name |
| `--author=` | خيار | Author name |
| `--force` | خيار | Replace an existing folder |

## `qalam:make:theme`

ينشئ قالبًا جديدًا: نسخة كاملة من القالب الافتراضي، أو قالبًا فرعيًا.

```
php artisan qalam:make:theme <slug> [--child-of=] [--name=] [--author=] [--force]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `slug` | معامل إلزامي | Lowercase letters, digits and dashes |
| `--child-of=` | خيار | Make a child theme of this theme |
| `--name=` | خيار | Display name |
| `--author=` | خيار | Author name |
| `--force` | خيار | Replace an existing folder |

## `qalam:media:optimize`

Make the sizes and AVIF or WebP copies of uploaded images, in batches on the queue

```
php artisan qalam:media:optimize [--all] [--batch=]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `--all` | خيار | Remake every image, not only those without a modern copy |
| `--batch=` | خيار | Images per batch |

## `qalam:optimize`

Cache config, routes, views and events, then reset OPcache; undone step by step if anything fails

```
php artisan qalam:optimize
```

## `qalam:plugin:activate`

يفعّل إضافة.

```
php artisan qalam:plugin:activate <slug>
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `slug` | معامل إلزامي |  |

## `qalam:plugin:deactivate`

يعطّل إضافة.

```
php artisan qalam:plugin:deactivate <slug>
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `slug` | معامل إلزامي |  |

## `qalam:plugin:install`

يثبّت إضافة أو يحدّثها من المتجر أو من ملف ZIP.

```
php artisan qalam:plugin:install <source> [--activate]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `source` | معامل إلزامي | A market slug or the path of a plugin ZIP file |
| `--activate` | خيار | Activate the plugin after installing it |

## `qalam:plugin:list`

يعرض الإضافات المثبّتة.

```
php artisan qalam:plugin:list [--status=]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `--status=` | خيار | Only plugins with this status (active, inactive, installed, failed) |

## `qalam:plugin:remove`

يزيل إضافة: يتراجع عن جداولها ويحذف ملفاتها.

```
php artisan qalam:plugin:remove <slug> [--force]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `slug` | معامل إلزامي |  |
| `--force` | خيار | Do not ask for confirmation |

## `qalam:plugin:rollback`

يعيد الإضافة إلى نسختها قبل آخر تحديث.

```
php artisan qalam:plugin:rollback <slug>
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `slug` | معامل إلزامي |  |

## `qalam:plugin:update`

يحدّث الإضافات من متجر قلم.

```
php artisan qalam:plugin:update [slug] [--all]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `slug` | معامل اختياري | The plugin to update |
| `--all` | خيار | Update every plugin with a newer market version |

## `qalam:publish-scheduled`

ينشر المقالات المجدولة التي حان وقتها.

لا يقبل هذا الأمر ‎--json ولا ‎--lang.

```
php artisan qalam:publish-scheduled
```

## `qalam:search:reindex`

يعيد بناء فهرس البحث.

```
php artisan qalam:search:reindex [--fresh]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `--fresh` | خيار | Start over even if a rebuild is in progress |

## `qalam:theme:activate`

يجعل قالبًا هو القالب الحالي.

```
php artisan qalam:theme:activate <slug>
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `slug` | معامل إلزامي |  |

## `qalam:theme:install`

يثبّت قالبًا أو يحدّثه من المتجر أو من ملف ZIP.

```
php artisan qalam:theme:install <source> [--activate]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `source` | معامل إلزامي | A market slug or the path of a theme ZIP file |
| `--activate` | خيار | Use the theme after installing it |

## `qalam:theme:list`

يعرض القوالب المثبّتة.

```
php artisan qalam:theme:list
```

## `qalam:theme:rollback`

يعيد القالب إلى نسخته قبل آخر تحديث.

```
php artisan qalam:theme:rollback <slug>
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `slug` | معامل إلزامي |  |

## `qalam:update:apply`

ينزّل أحدث نسخة من قلم ويثبّتها.

```
php artisan qalam:update:apply [--finish] [--force]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `--finish` | خيار | Only finish an update that was already downloaded |
| `--force` | خيار | Do not ask for confirmation |

## `qalam:update:check`

يبحث في متجر قلم عن نسخة أحدث من قلم.

```
php artisan qalam:update:check
```

## `qalam:user:create`

ينشئ حساب مستخدم.

```
php artisan qalam:user:create <email> [--name=] [--role=] [--password=]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `email` | معامل إلزامي |  |
| `--name=` | خيار | Display name |
| `--role=` | خيار | Role name |
| `--password=` | خيار | Password (asked for when left out; generated with --no-interaction) |

## `qalam:user:reset-2fa`

يوقف التحقق بخطوتين لمستخدم فقد جهازه.

```
php artisan qalam:user:reset-2fa <email> [--force]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `email` | معامل إلزامي |  |
| `--force` | خيار | Do not ask for confirmation |

## `qalam:user:role`

يعرض دور المستخدم أو يغيّره.

```
php artisan qalam:user:role <email> [role]
```

| الاسم | النوع | التفاصيل |
|---|---|---|
| `email` | معامل إلزامي |  |
| `role` | معامل اختياري | The new role; leave out to show the current roles |
