---
title: "الواجهة البرمجية REST"
description: "نقاط الوصول، والمفاتيح وصلاحياتها، والأخطاء، والويب هوكس، والوضع بلا واجهة، ونقاط الإضافات في الإصدار الأول من واجهة قلم البرمجية REST."
lang: ar
dir: rtl
slug: api
order: 50
---

# الواجهة البرمجية REST (الإصدار v1)

يقدّم قلم واجهة برمجية JSON تحت `/api/v1`. في لوحة التحكم قسم **الواجهة البرمجية** فيه ثلاث صفحات: الإعدادات، ومفاتيح الوصول، والويب هوكس. ويستطيع المديرون قراءة وصف OpenAPI 3.1 المولَّد على `/api/docs` (وبصيغة JSON على `/api/docs.json`).

## تشغيلها

الواجهة البرمجية تعمل افتراضياً. في **الواجهة البرمجية ← إعدادات الواجهة البرمجية** يمكنك:

- إيقاف الواجهة البرمجية (عندها يجيب كل طلب إلى `/api/v1` بالرمز 404 `api_disabled`)؛
- تحديد مصادر المتصفح المسموح لها باستدعائها (CORS)، واحداً في كل سطر، أو `*`؛
- ضبط حدود الطلبات في الدقيقة لكل مفتاح ولكل عنوان زائر؛
- ضبط مدة صلاحية روابط معاينة المسودات؛
- تشغيل **الوضع بلا واجهة (Headless)** (انظر أدناه).

## المصادقة

قراءة المحتوى المنشور لا تحتاج مفتاحاً. كل ما عدا ذلك يستخدم مفتاح Bearer:

```http
Authorization: Bearer 12|qalam_xxxxxxxxxxxxxxxx
```

أنشئ المفاتيح من **الواجهة البرمجية ← مفاتيح الواجهة البرمجية**. كل مفتاح يتبع المستخدم الذي أنشأه، ولا يستطيع أبداً أكثر مما يسمح به دور ذلك المستخدم. وللمفتاح أيضاً صلاحيات تضيّق ما يستطيعه أكثر:

| الصلاحية | تسمح بـ |
|---|---|
| `content:read` | المسودات، والمحتوى الخاص، والمراجعات، والحفظ التلقائي، وروابط المعاينة، ومكتبة الوسائط |
| `content:write` | إنشاء المقالات والصفحات والتصنيفات والوسوم والقوائم وتعديلها وحذفها (تشمل `content:read`) |
| `media:write` | رفع الوسائط وتعديلها ونقلها وحذفها |
| `settings:write` | تغيير إعدادات الموقع العامة |
| `users:read` | حقول المستخدمين الخاصة (البريد والأدوار) |
| `users:write` | إنشاء المستخدمين وتعديلهم وحذفهم |

تستطيع الإضافات إضافة صلاحيات عبر الفلتر `api.abilities`. يمكن أن يكون للمفتاح تاريخ انتهاء، وتعرض صفحة المفاتيح آخر استخدام لكل مفتاح. يظهر المفتاح نفسه مرة واحدة فقط، عند إنشائه. تغيير كلمة مرور المستخدم أو إعادة تعيينها يلغي كل مفاتيحه.

ما دام الموقع في وضع الصيانة أو «قريبًا»، تجيب الطلبات التي بلا مفتاح بالرمز 503 `maintenance` (إلا من عناوين IP المسموح بها)، وتعمل الطلبات التي معها مفتاح كالمعتاد.

## الطلبات والردود

- أرسل `Accept-Language: en` (أو `ar`، أو أي لغة مفعّلة) لتصلك الرسائل بتلك اللغة، وتحمل الردود `Content-Language`.
- القوائم مرقّمة بالصفحات: `?page=2&per_page=20` (يصل `per_page` حتى 100). يحتوي الرد على `data` و`links` و`meta`.
- رتّب بـ `?sort=-published_at,title` (الشرطة في البداية تعني ترتيباً تنازلياً).
- ابحث بـ `?search=word`. المقالات والصفحات والمدخلات تستخدم [بحث الموقع](search.md) (توحيد النص العربي وتجذيعه) وتعود الأقرب أولاً ما لم تمرّر `sort`.
- وسّع العلاقات بـ `?include=author,categories,tags,featured_media,parent,translations`.
- اطلب حقولاً أقل بـ `?fields=id,title,slug` (يبقى `id` دائماً).
- تقبل المقالات والصفحات `locale` و`slug` و`status` (`published` افتراضياً، و`any` للمحررين) و`category` و`tag` و`author` و`parent` و`translation_group` و`after` و`before`.
- يمكن جلب المقالة أو الصفحة برقمها أو باسمها المختصر: `/api/v1/posts/hello-world`.

## الأخطاء

تتبع الأخطاء المعيار RFC 9457 (`application/problem+json`):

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

تضيف أخطاء التحقق (422) كائن `errors` مفاتيحه أسماء الحقول. وعند تجاوز حدود الطلبات يكون الرد 429 مع `Retry-After`.

## نقاط الوصول

| الطريقة والمسار | المفتاح |
|---|---|
| `GET /api/v1` | — |
| `GET /settings` · `PATCH /settings` | — · `settings:write` |
| `GET /posts` · `GET /posts/{id\|slug}` | — |
| `POST /posts` · `PATCH /posts/{id}` · `DELETE /posts/{id}` | `content:write` |
| `GET /posts/{id}/revisions` · `GET /revisions/{id}` · `POST /revisions/{id}/restore` | `content:read` · `content:read` · `content:write` |
| `GET\|PUT\|DELETE /posts/{id}/autosave` | `content:read` / `content:write` |
| `POST /posts/{id}/preview-link` · `GET /preview/{id}?signature=…` | `content:read` · رابط موقّع |
| `/pages…` | مثل المقالات |
| `GET /types` | — |
| `GET\|POST /content/{type}` · `GET\|PATCH\|DELETE /content/{type}/{id}` | مثل المقالات، لأي [نوع محتوى](content-types.md) |
| `GET /categories` · `GET /tags` (و`/{id\|slug}`) | — |
| `POST\|PATCH\|DELETE /categories…` · `/tags…` | `content:write` |
| `GET /media` · `GET /media/{id}` | `content:read` |
| `POST /media` (حقل `file` بصيغة multipart) · `PATCH /media/{id}` · `POST /media/move` · `DELETE /media/{id}` | `media:write` |
| `GET /menus` · `GET /menus/{id}` | — |
| `POST\|PATCH\|DELETE /menus…` | `content:write` |
| `GET /users` · `GET /users/{id\|slug}` · `GET /users/me` | — · — · أي مفتاح |
| `POST\|PATCH\|DELETE /users…` | `users:write` |

تحمل المقالات والصفحات والعناصر قيم حقولها المخصصة في `fields`، وتضيفها القوائم مع `?include=fields`.

يُرسل محتوى المقالة إما في `content_html` أو مستنداً للمحرر (`content: {"type": "doc", ...}`). تعيد الردود العامة HTML المعروض في `content.html`، ويحصل المحررون أيضاً على `content.document`.

يقبل الحقلان `alt` و`caption` في الوسائط نصاً (يُحفظ للغة الطلب) أو كائناً مثل `{"ar": "…", "en": "…"}`.

## معاينة المسودات

يعيد `POST /posts/{id}/preview-link` رابطاً موقّعاً يعرض المسودة لكل من يملكه، حتى تنتهي مدته (60 دقيقة افتراضياً). استخدمه لمعاينة المسودات في واجهة أمامية منفصلة.

## الوضع بلا واجهة

عند تشغيل الوضع بلا واجهة يتوقف قلم عن تقديم القالب العام. يُحوَّل الزوار إلى عنوان الواجهة الأمامية المضبوط في إعدادات الواجهة البرمجية مع المسار نفسه، أو تظهر لهم صفحة 404 قصيرة إن لم يُضبط عنوان. تبقى لوحة التحكم والواجهة البرمجية ومسارات الإضافات تعمل.

## الويب هوكس

ترسل **الواجهة البرمجية ← الويب هوكس** بيانات JSON موقّعة إلى عناوينك عند حدوث شيء.

أحداث النظام: `post.published` و`post.updated` و`post.deleted` و`media.uploaded` و`form.submitted` (من إضافة النماذج). تضيف الإضافات أحداثاً أخرى عبر الفلتر `api.webhook_events` وترسلها بـ `App\Api\Webhooks\Webhooks::dispatch($event, $data)`.

يحمل كل طلب:

```http
X-Qalam-Event: post.published
X-Qalam-Delivery: 2b9c…   (unique id)
X-Qalam-Timestamp: 1765270000
X-Qalam-Signature: sha256=<hex HMAC-SHA256 of "timestamp.body" with the webhook secret>
```

تحقق من التوقيع وارفض الطوابع الزمنية القديمة:

```php
$expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
hash_equals($expected, $signature);
```

تمر عمليات الإرسال عبر قائمة الانتظار في قاعدة البيانات، ومشغّل المهام المجدولة في قلم (`schedule:run` من Cron) يعالجها أصلاً كل دقيقة، فلا حاجة إلى عامل إضافي على الاستضافة المشتركة. يُعاد الإرسال الفاشل 4 مرات أخرى (بعد دقيقة، ثم 5 دقائق، ثم 30 دقيقة، ثم ساعتين). تعرض صفحة الويب هوكس آخر 200 عملية إرسال لكل ويب هوك، ويمكنها إعادة إرسال أي منها. تُرفض العناوين على الشبكات الخاصة أو المحلية ما لم يُضبط `QALAM_WEBHOOKS_ALLOW_PRIVATE=true`.

## نقاط الإضافات

يمكن للإضافة أن تحمل ملف `api.php`. تُركَّب مساراته على `/api/v1/plugins/{slug}/…` بوسائط الواجهة البرمجية (أخطاء JSON، واللغة، وحدود الطلبات)، وتُسمّى `api.plugins.{slug}.…`:

```php
use Illuminate\Support\Facades\Route;

Route::get('stats', fn () => ['data' => ['visits' => 10]])->name('stats');
Route::post('sync', SyncController::class)->middleware(['auth:sanctum', 'ability:content:write']);
```

يمر كل مورد من موارد النظام عبر الفلتر `api.response.{resource}` (`post` و`page` و`category` و`tag` و`media` و`user` و`menu` و`revision`) بالمعاملات `(array $data, Model $model, Request $request)`، لتستطيع الإضافات إضافة حقول.
