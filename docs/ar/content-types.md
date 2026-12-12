---
title: "أنواع المحتوى والحقول المخصصة"
description: "سجّل أنواع محتوى من الكود، وأضف مجموعات الحقول، واستخدم قيمها في القوالب والواجهة البرمجية والبحث، وغيّر الروابط الدائمة."
lang: ar
dir: rtl
slug: content-types
order: 45
---

# أنواع المحتوى والحقول المخصصة

في قلم نوعان أساسيان: المقالات والصفحات. يستطيع صاحب الموقع إضافة أنواع أخرى، ومجموعات حقول تضيف حقولًا إلى أي نوع.

## إضافة نوع من لوحة التحكم

افتح **النظام ← نموذج المحتوى ← أنواع المحتوى**، واختر للنوع معرّفًا مثل `projects`، واسمًا بالعربية والإنجليزية، وأيقونة، وأجزاء المحرر التي يستخدمها. تظهر عناصر النوع في مجموعة **المحتوى** في القائمة، باسم النوع بصيغة الجمع. يكون الأرشيف في `/projects` وكل عنصر في `/projects/{slug}`.

## تسجيل نوع من إضافة

استدعِ `ContentTypes::register()` من دالة `register()` في إضافتك:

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

| الخيار | معناه |
|---|---|
| `name` و`plural` و`description` | نص، أو `['ar' => ..., 'en' => ...]` |
| `icon` | اسم أيقونة من Heroicons |
| `supports` | أيٌّ من `editor` و`excerpt` و`thumbnail` و`categories` و`tags` و`revisions`. الافتراضي `editor` و`excerpt` و`thumbnail` و`revisions` |
| `has_archive` | هل يعرض `/{slug}` قائمة العناصر. الافتراضي `true` |
| `per_page` | عدد العناصر في صفحة الأرشيف، من 1 إلى 100. الافتراضي 12 |
| `sort` | الترتيب في قوائم لوحة التحكم |
| `templates` | أسماء قوالب إضافية تُجرَّب أولًا: `single-library.twig` و`archive-library.twig` في هذا المثال |

المعرّف من 2 إلى 30 حرفًا إنجليزيًا صغيرًا أو رقمًا أو شرطة، ويبدأ بحرف. الكلمات المحجوزة مثل `post` و`page` و`author` ترمي `InvalidArgumentException`. إذا أنشأ صاحب الموقع نوعًا بالمعرّف نفسه فنوعه هو المعتمد. تزيل `ContentTypes::unregister('books')` النوع المسجّل، وتبقى عناصره في قاعدة البيانات.

## القوالب

يستخدم العنصر الواحد أول قالب موجود من `single-{type}.twig` ثم `single.twig` ثم `index.twig`. ويستخدم الأرشيف `archive-{type}.twig` ثم `archive.twig` ثم `index.twig`. ويصل إلى كليهما المتغير `post_type` وفيه `name` و`singular` و`slug` و`description` و`icon` و`url`.

## الحقول المخصصة

تضيف **النظام ← نموذج المحتوى ← الحقول المخصصة** حقولًا إلى المقالات أو الصفحات أو أي نوع محتوى أو صفحة خيارات الموقع. أنواع الحقول: نص، ونص طويل، ونص منسّق، ورقم، ورابط URL، ورابط بنص، وبريد، وتاريخ، ووقت، واختيار، ومربع اختيار، وصورة، ومعرض، وملف، ولون، ومكرِّر، وعلاقة، ومحتوى مرن، وخريطة.

يُخزَّن حقل التاريخ بصيغة `YYYY-MM-DD`. ويعرض خيار **التقويم** التاريخ ميلاديًا، أو هجريًا (أم القرى)، أو حسب إعداد التاريخ في الموقع.

## استخدام قيم الحقول

في Twig تجد القيم في `post.fields`، وخيارات الموقع في `options`:

```twig
<p>{{ post.fields.writer }}</p>
<time datetime="{{ post.fields.written }}">{{ post.fields.written_label }}</time>
{% for row in post.fields.chapters %}<li>{{ row.title }}</li>{% endfor %}
<footer>{{ options.phone }}</footer>
```

لحقول الاختيار والتاريخ أيضًا `{name}_label`: نص الخيار، أو التاريخ بعد تنسيقه.

في الواجهة البرمجية، لكل مقال وصفحة وعنصر مفرد كائن `fields`. وتضمّنه القوائم مع `?include=fields`. يصف `GET /api/v1/types` كل نوع وحقوله، ويعرض `/api/v1/content/{type}` العناصر وينشئها ويعدّلها ويحذفها بالمعاملات نفسها التي يقبلها `/api/v1/posts`.

يُضاف نص الحقول إلى بحث الموقع، فالبحث عن قيمة يجد العنصر.

## الروابط الدائمة

تغيّر **النظام ← نموذج المحتوى ← الروابط الدائمة** الجزء الأول من العناوين: `blog` للمقالات، و`category` و`tag` و`author`، ومعرّف كل نوع محتوى. بعد التغيير يجيب العنوان القديم بتحويل `301` إلى الجديد، فتبقى الروابط وترتيب البحث كما هي. والتغييرات المتتالية تبقى تحوّل إلى العنوان الحالي. لا تكون البادئة كلمة محجوزة مثل `admin` أو `api`، ولا تتكرر بادئة مرتين.

## الخطافات

تتبع خطافات المحتوى الصيغة `domain.entity.event`، مثل `content.post.created` و`content.post.publishing` و`content.fields.saved` و`display.post.title` و`query.archive.posts`. راجع [مرجع الخطافات](hooks.md) للقائمة الكاملة.
