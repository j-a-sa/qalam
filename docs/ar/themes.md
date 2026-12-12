---
title: "تطوير القوالب"
description: "بنية القالب، وترتيب اختيار القوالب، والقوالب الفرعية، والتخصيص، ودوال Twig، والاتجاه من اليمين لليسار، والخطوط."
lang: ar
dir: rtl
slug: themes
order: 40
---

# تطوير القوالب

القوالب مجلدات من قوالب [Twig](https://twig.symfony.com). تعمل داخل **بيئة معزولة**: لا PHP، ولا وصول إلى الملفات، ولا أسرار. يجب أن يعمل كل قالب بالعربية (من اليمين لليسار) وبالإنجليزية (من اليسار لليمين).

## ابدأ من هيكل جاهز

```
php artisan qalam:make:theme my-theme
php artisan qalam:make:theme my-child --child-of=qalam-default
php artisan qalam:theme:activate my-theme
```

دون `--child-of` ينسخ `qalam:make:theme` القالب الافتراضي إلى `themes/my-theme` باسم وإصدار جديدين، جاهزاً للتعديل. ومع `--child-of` ينشئ قالباً فرعياً لا يحمل إلا ما تغيّره: ملف `theme.json`، وملف أنماط يحمّل أنماط الأب، وملف `single.twig` يوسّع ملف الأب.

## البنية

```
themes/my-theme/
├── theme.json
├── templates/
│   ├── layout.twig
│   ├── index.twig
│   ├── single.twig
│   ├── page.twig
│   ├── archive.twig
│   ├── search.twig
│   ├── 404.twig
│   └── partials/
├── assets/            # copied to public/themes/my-theme/ on activation
│   ├── style.css
│   └── fonts/<font-slug>/{regular,medium,bold}.woff2
└── lang/
    ├── ar.json
    └── en.json
```

تُرفض ملفات PHP و`.phtml` و`.phar` وسكربتات الأوامر وملفات `.htaccess` عند رفع ملف ZIP لقالب.

## ملف theme.json

```json
{
    "name": "My Theme",
    "slug": "my-theme",
    "version": "1.0.0",
    "author": "Your name",
    "description": "Short description",
    "parent": null,
    "supports": ["rtl", "ltr", "menus", "featured-image", "search", "pagination"],
    "credit_badge": "auto",
    "tokens": {
        "colors": { "primary": "#0F5C57", "accent": "#E3A23B", "background": "#fbfaf7", "text": "#1d1d1f", "footer_bg": "#0f1f20" },
        "fonts": { "body": "IBM Plex Sans Arabic", "heading": "IBM Plex Sans Arabic" },
        "layout": { "content_width": "720px" }
    },
    "customizer": {
        "colors": ["primary", "accent", "background", "text", "footer_bg"],
        "fonts": ["body", "heading"]
    }
}
```

- تتحول `tokens` إلى متغيرات CSS: `--q-primary` و`--q-footer-bg` و`--q-font-body` و`--q-content-width`…
- يحدد `customizer` القيم التي يستطيع صاحب الموقع تغييرها من **المظهر ← القالب والتخصيص**. اختيارات صاحب الموقع تحل محل قيم `tokens` وتصل إلى القالب بمتغيرات CSS نفسها، لذا استخدم `var(--q-primary)` وأمثاله في CSS بدل الألوان الثابتة.
- `credit_badge`: إما `light` (نص أبيض للتذييل الداكن) أو `dark` (نص داكن للتذييل الفاتح) أو `auto` (يُحدَّد من `footer_bg`).
- `bundles` (اختياري): ملفات تُجمع وتُضغط في ملف واحد عند نشر القالب، مثل `{"site.css": ["base.css", "blog.css"]}`.

## ترتيب اختيار القوالب

يختار قلم أول ملف موجود:

| الصفحة | الملفات بالترتيب |
|---|---|
| الرئيسية | `front-page` ← `home` ← `index` |
| المقالة | `single-{slug}` ← `single` ← `index` |
| الصفحة | `page-{template}` ← `page-{slug}` ← `page` ← `index` |
| التصنيف | `category-{slug}` ← `category` ← `archive` ← `index` |
| الوسم | `tag-{slug}` ← `tag` ← `archive` ← `index` |
| البحث | `search` ← `index` |
| غير موجود | `404` ← `index` |

`{template}` هو قيمة حقل **القالب** في الصفحة.

## القوالب الفرعية

اكتب `"parent": "qalam-default"`. أي ملف غير موجود في القالب الفرعي يُحمَّل من الأب. لتوسيع ملف من الأب بالاسم نفسه استخدم النطاق `@parent`:

```twig
{% extends '@parent/single.twig' %}
{% block content %}<div class="my-wrapper">{{ parent() }}</div>{% endblock %}
```

يبحث `asset('style.css')` في القالب الفرعي أولاً، ثم في الأب. القالب الفرعي الذي يحمل ملف `assets/style.css` خاصاً به يحل محل ملف أنماط الأب، لذا ابدأه بـ `@import url("../qalam-default/style.css");` لتحتفظ بأنماط الأب وتضيف أنماطك بعدها.

## الأجزاء

يطبع `{{ partial('name') }}` الملف `templates/partials/name.twig`. يبحث في القالب النشط أولاً ثم في الأب، ويمرّر المتغيرات الحالية. أضف متغيرات أو غيّرها بمعامل ثانٍ: `{{ partial('post-card', {post: post}) }}`. تتكون الأسماء من حروف إنجليزية صغيرة وأرقام و`-` و`_`، مع `/` للمجلدات الفرعية.

يتكون القالب الافتراضي من هذه الأجزاء: `head` و`header` و`brand` و`navigation` و`search-form` و`footer` و`footer-menu` و`post-list` و`post-card` و`pagination` و`empty-state` و`archive-header` و`search-header` و`search-filters` و`post-header` و`post-categories` و`post-meta` و`featured-image` و`post-content` و`post-tags` و`page-header` و`child-pages` و`not-found`.

لتغيير جزء في قالب فرعي، أضف ملفاً بالاسم نفسه، مثل `templates/partials/post-meta.twig`. ويبقى الباقي من الأب.

تستطيع الإضافة استبدال أي جزء عبر الفلتر `theme.partial.{name}`، الذي يستقبل الـ HTML والاسم والمتغيرات:

```php
Hooks::filter('theme.partial.header', fn (string $html, string $name, array $context) => view('my-plugin::header', ['site' => $context['site']])->render());
```

إن لم يحمل القالب جزءاً بهذا الاسم لا يطبع `partial()` شيئاً، إلا إن وفّرت إضافة الـ HTML عبر الفلتر. تُهرَّب مخرجات الجزء نفسه كأي قالب، وما تعيده الإضافة يُطبع كما هو.

## المتغيرات

متاحة في كل القوالب:

| المتغير | المحتوى |
|---|---|
| `site` | `title` و`tagline` و`url` و`logo` و`locale` و`dir` و`default_locale` |
| `theme` | `slug` و`name` و`version` و`tokens` |
| `request` | `path` و`url` و`query` (نص البحث) |
| `locale` و`dir` | لغة الصفحة الحالية واتجاهها |
| `seo` | بيانات تستخدمها `qalam_head()` |
| `year` | السنة الحالية |

حسب الصفحة: `post` (المقالة)، و`page` و`children` (الصفحة)، و`posts` و`pagination` (القوائم)، و`archive` (التصنيف والوسم)، و`search` (`query` و`total` و`filters` و`suggestion`، ولكل مقالة `snippet`، راجع [البحث](search.md))، والمؤشرات `is_home` و`is_single` و`is_page` و`is_archive` و`is_search` و`is_404`.

حين تضبط **الإعدادات ← القراءة** صفحةً لتكون الصفحة الرئيسية، يعرض `/` الملف `front-page.twig` (ويعود إلى ملفات الصفحة المعتادة إن لم يوجد) مع ضبط `is_front_page`، وتعرض صفحة المقالات المختارة الملف `home.twig` مع `is_posts_page` ومع تلك `page`.

تحتوي المقالة على: `title` و`url` و`excerpt` (الملخص المكتوب، أو أول 30 كلمة) و`summary` (الملخص المكتوب فقط، فارغ إن لم يوجد) و`content` (HTML، اطبعه بـ `|raw`) و`locale` و`dir` و`published_at` و`reading_minutes` و`author.name` و`categories` و`tags` و`featured_image` (`url` و`thumbnail` و`medium` و`large` و`alt` و`width` و`height`).

## الدوال والفلاتر

| الاسم | الاستخدام |
|---|---|
| `{{ qalam_head() }}` | **إلزامية** داخل `<head>`: العنوان والوسوم الوصفية وOpen Graph والأيقونة والخطوط ومتغيرات CSS |
| `{{ qalam_credit() }}` | شارة «يعمل بقلم». ضعها في التذييل، وإن لم يضعها القالب تُضاف قبل `</body>` تلقائياً. لا يستطيع القالب إخفاءها، ويوقفها صاحب الموقع فقط من الإعدادات ← عام |
| `{{ hook('name') }}` | مخرجات الإضافات. النقاط الافتراضية: `head` و`before_main` و`after_main` و`before_content` و`after_content` و`footer` و`body_end` |
| `{{ partial('name') }}` | جزء من `templates/partials/` يستطيع القالب الفرعي أو الإضافة استبداله (راجع قسم الأجزاء أعلاه) |
| `menu('primary')` | عناصر القائمة: `label` و`url` و`target` و`active` و`children` |
| `setting('general.site_title')` | الإعدادات العامة فقط (`general.*` و`appearance.*` و`seo.*`) |
| `asset('style.css')` | رابط ملف داخل `assets/` في القالب (نسخته المضغوطة إن وُجدت) |
| `{{ stylesheet('style.css') }}` | وسم `<link>` لملف الأنماط مع تحميله مسبقًا؛ ومع `assets/critical.css` تُدرج القواعد الحرجة ويُحمَّل الملف الكامل بعد المحتوى (راجع [الأداء](performance.md)) |
| `{{ image(post.featured_image, {size, sizes, class, priority}) }}` | عنصر `<picture>` بصيغة AVIF أو WebP مع `srcset` و`sizes` والعرض والارتفاع والتحميل الكسول، أو `fetchpriority="high"` حين تكون `priority` صحيحة. يضبط قلم `picture{display:contents}` فنسّق `img` كما كنت تفعل. مرّر `priority: true` لصورة الصفحة الرئيسة فقط |
| `url('search')` | رابط كامل داخل الموقع |
| `<script nonce="{{ csp_nonce() }}">` | رمز سياسة أمان المحتوى للصفحة. ضعه على كل وسم `<script>` مضمّن، وإلا توقف السكربت عن العمل حين يفرض الموقع السياسة (راجع [الأمان](security.md)) |
| `__('theme.read_more')` | ترجمة من ملفات `lang/*.json` في القالب أو من قلم |
| `dir()` و`is_rtl()` | دوال الاتجاه |
| `\|qalam_date` | التاريخ بتقويم الموقع وتنسيقه وأرقامه. `post.published_at\|qalam_date(true)` يضيف الوقت |
| `\|qalam_time` | الوقت فقط |
| `\|digits` | يحوّل الأرقام إلى الهندية حين يستخدمها الموقع |
| `\|number(2)` و`\|currency('SAR')` و`\|percent` و`\|local_date('d MMMM y')` | الأرقام والعملات والنسب والتواريخ كما تكتبها لغة الصفحة (انظر [اللغات](languages.md)) |
| `\|excerpt(30)` | ملخص نصي من HTML |
| `{% apply region('header') %}…{% endapply %}` | أحط به رأس الموقع وتذييله في `layout.twig` (`region('header')` و`region('footer')`) لتستطيع إضافة أن تستبدلها عبر الفلترين `theme.region.header` و`theme.region.footer`. دون إضافة كهذه لا تتغير المخرجات |

الوسوم القياسية المسموحة: `if` و`for` و`set` و`block` و`extends` و`include` و`embed` و`macro` و`import` و`from` و`with` و`apply` و`verbatim` و`autoescape`، والوسم `{% cache 'name' seconds %}…{% endcache %}` الذي يحفظ جزءًا للزوار حتى يتغير المحتوى (راجع [الأداء](performance.md)). تُهرَّب المخرجات تلقائياً.

## الاتجاهان

- استخدم خصائص CSS المنطقية: `margin-inline-start` و`padding-inline` و`inset-inline-end` و`border-inline-start` و`text-align: start`.
- ضع `lang="{{ post.locale }}" dir="{{ post.dir }}"` على عناصر المقالة لتُقرأ المقالات الإنجليزية صحيحة في المواقع العربية، والعكس.
- لا تكتب يميناً أو يساراً ثابتين في التخطيط.

## الخطوط

لا يحمّل قلم خطوطاً من خدمات خارجية. ضع ملفات الخط في `assets/fonts/<slug>/regular.woff2` و`medium.woff2` و`bold.woff2` بهذه الأسماء: `ibm-plex-sans-arabic` و`tajawal` و`cairo` و`almarai` و`noto-kufi-arabic` و`readex-pro`. يضيف قلم قواعد `@font-face` تلقائياً. ودون الملفات يُستخدم خط النظام.

## التحزيم والنشر

اضغط مجلد القالب في ملف ZIP (بحيث يكون `my-theme/theme.json` في أعلاه) وارفعه من **المظهر ← القوالب**، أو شغّل `php artisan qalam:theme:install path/to/my-theme.zip`. رفع إصدار أحدث من قالب مثبّت يرقّيه، والأمر `php artisan qalam:theme:rollback my-theme` يعيد الإصدار السابق.

لمشاركته مع كل مواقع قلم، راجع [النشر في المتجر](publishing.md).
