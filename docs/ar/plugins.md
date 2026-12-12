---
title: "تطوير الإضافات"
description: "بنية إضافات قلم ودورة حياتها وخطافاتها وإعداداتها وترحيلاتها وكتلها ومهامها المجدولة واختبارها وتتبّع أخطائها."
lang: ar
dir: rtl
slug: plugins
order: 30
---

# تطوير الإضافات

تضيف الإضافات مزايا جديدة دون المساس بملفات النظام. هي حزم PHP لا تُحمَّل إلا وهي مفعّلة، ويحميها **الوضع الآمن**: إن رمت الإضافة خطأً عند التشغيل أو داخل خطّاف، أو سببت خطأً قاتلاً، تُعطَّل تلقائياً ويستمر الموقع في العمل.

## ابدأ من هيكل جاهز

```
php artisan qalam:make:plugin my-plugin --name="My Plugin"
php artisan qalam:plugin:activate my-plugin
vendor/bin/pest plugins/my-plugin/tests
```

ينشئ `qalam:make:plugin` إضافة تعمل، فيها ملف تعريف، وفلتر وإجراء للمثال، ومسار عام، وترحيل ونموذج، وصفحة إعدادات، وترجمة عربية وإنجليزية، ومهمة مجدولة، واختبار Pest، وملف README، وملف CHANGELOG. وإضافة **Hello Qalam** المرفقة (`plugins/hello-qalam`) تعرض بقية المزايا: صفحات لوحة التحكم، وكتل المحرر، وأجزاء القوالب.

## البنية

```
plugins/my-plugin/
├── plugin.json
├── settings.json            # optional: generates the settings screen
├── routes.php               # optional: public routes
├── api.php                  # optional: REST endpoints under /api/v1/plugins/my-plugin
├── src/
│   └── Plugin.php
├── database/migrations/     # optional
├── resources/views/         # optional: Blade views for admin pages (namespace my-plugin::)
├── templates/               # optional: Twig partials and pages for themes (namespace @my-plugin/)
├── lang/{ar,en}/*.php       # optional: __('my-plugin::file.key') or $this->trans('file.key')
├── tests/                   # optional: Pest tests
└── CHANGELOG.md
```

## ملف plugin.json

```json
{
    "name": { "ar": "إضافتي", "en": "My Plugin" },
    "slug": "my-plugin",
    "version": "1.0.0",
    "description": { "ar": "…", "en": "…" },
    "author": "Your name",
    "class": "MyPlugin\\Plugin",
    "namespace": "MyPlugin\\",
    "permissions": ["db", "admin-pages"],
    "requires": {
        "php": ">=8.3",
        "qalam": ">=1.0.0",
        "plugins": []
    }
}
```

- اسم المجلد هو الاسم المختصر (slug): حروف إنجليزية صغيرة وأرقام وشرطات.
- يُحمَّل مجلد `src/` تلقائياً بمعيار PSR-4 تحت `namespace`.
- `requires.qalam` هو أقدم إصدار من قلم اختبرت عليه. راجع [الإصدارات والإيقاف التدريجي](versioning.md).
- يذكر `requires.plugins` الأسماء المختصرة للإضافات التي يجب تفعيلها أولاً. يرفض قلم تعطيل إضافة أو حذفها ما دامت إضافة مفعّلة أخرى تحتاجها.
- يذكر `permissions` ما تستخدمه الإضافة: `db` و`http-outbound` و`filesystem` و`mail` و`api-routes` و`admin-pages` و`cron`. يعرضه قلم قبل التثبيت أو التحديث وينبّه إلى الاستخدام غير المعلن. راجع [الأمان](security.md).

## دورة الحياة

| الخطوة | ما الذي يعمل |
|---|---|
| التثبيت (رفع الملف، أو المتجر، أو `qalam:plugin:install`) | تُفك الملفات في `plugins/{slug}`. لا يعمل شيء بعد. |
| التفعيل | تعمل الترحيلات، ثم `activate()`، ثم `register()` و`boot()`. يُطلق `plugin.activated`. |
| كل طلب ما دامت مفعّلة | `register()` (أضف الخطاطيف هنا)، ثم `boot()`، ثم `qalam.booted` بعد تشغيل كل الإضافات. |
| الترقية (رفع إصدار أحدث) | تعمل الترحيلات الجديدة، ويعمل `activate()` مرة أخرى بالشيفرة الجديدة، في الطلب التالي. |
| التعطيل | `deactivate()`، ثم تُزال خطاطيفها. يُطلق `plugin.deactivated`. تبقى الجداول والإعدادات. |
| الحذف (`qalam:plugin:remove`) | `uninstall()`، ثم يُتراجع عن ترحيلاتها ويُحذف مجلدها. |
| الرجوع (`qalam:plugin:rollback`) | تعود ملفات الإصدار السابق. تبقى البيانات التي غيّرها الإصدار الأحدث كما هي. |

```php
namespace MyPlugin;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;

class Plugin extends BasePlugin
{
    public function register(): void {}
    public function boot(): void {}
    public function activate(): void {}
    public function deactivate(): void {}
    public function uninstall(): void {}

    public function schedule(Schedule $schedule): void {}
    public function adminPages(): array { return []; }
    public function adminResources(): array { return []; }
    public function editorBlocks(): array { return []; }
    public function partials(): array { return []; }
}
```

دوال مساعدة: `$this->setting('key', $default)` و`$this->trans('messages.key')` و`$this->path('src')` و`$this->slug()`.

## الخطاطيف

```php
Hooks::action('post.published', fn (Post $post) => …, priority: 10);
Hooks::doAction('my-plugin.something', $data);

Hooks::filter('post.content', fn (string $html, Post $post) => $html.'…', priority: 10);
$value = Hooks::applyFilters('my-plugin.value', $value, $extra);
```

الأولوية الأقل تعمل أولاً، والمتساوية تعمل بترتيب التسجيل. سمِّ الخطاطيف التي تطلقها إضافتك بالصيغة `{slug}.{event}`.

إن كانت إضافتك تحوّل عنصراً في المحتوى إلى HTML (نموذج أو معرض أو مربع اشتراك) فسجّلها على `content.blocks` لا على `post.content`:

```php
Hooks::filter('content.blocks', fn (string $html) => str_contains($html, 'data-my-block') ? $this->expand($html) : $html);
```

لا يرتبط `content.blocks` بمقالة. يعمل داخل `post.content` بالأولوية 15 بعد فحص الوصول، ويعمل أيضاً على رأس الموقع وتذييله المبنيين من الأقسام المحفوظة، فتظهر كتلتك هناك أيضاً. أبقِ `post.content` للعمل الذي يعتمد على المقالة، كالإعلانات وفحص المحتوى الخاص بالأعضاء.

يذكر [مرجع الخطافات](hooks.md) كل خطافات النظام مع معاملاتها، والقيمة المُعادة، والإصدار الذي ظهرت فيه، ومثالاً عليها. وفي الموقع يعرض `php artisan qalam:hooks:list` القائمة نفسها، ومعها الخطاطيف التي تطلقها الإضافات المفعّلة، وعدد المستمعين لكل منها.

تُسمّى الخطافات بالصيغة `domain.entity.event`، مثل `content.post.created` و`display.post.title` و`query.archive.posts` و`admin.posts.columns` و`user.session.login`. وتبقى الأسماء الأقدم مثل `post.saved` تعمل. ولإضافة نوع محتوى من إضافة راجع [أنواع المحتوى والحقول المخصصة](content-types.md).

نقاط القالب المتاحة لـ `hook()`: `head` و`header` و`before_main` و`after_main` و`before_content` و`after_content` و`footer` و`body_end`. ابنِ روابط الواجهة بـ `ViewData::link('/path', $locale)` لتُطبَّق عليها فلاتر الروابط.

يعمل `frontend.response` قبل حفظ الصفحة في كاش الصفحات، فما تغيّره في HTML يُحفظ معها. تُقدَّم الصفحات المحفوظة في الكاش قبل أن يبدأ قلم، لذا على الإضافة التي يجب أن ترى كل طلب (وضع الصيانة، واختبارات A/B) أن تمسح كاش الصفحات عند تشغيلها، وأن تعيد `false` من `page_cache.store` ما دامت تعمل.

## شاشة الإعدادات

يولّد `settings.json` نموذجاً تفتحه بزر **الإعدادات** بجانب الإضافة المفعّلة في **النظام ← الإضافات والمتجر ← الإضافات**:

```json
{
    "fields": [
        { "key": "greeting", "type": "text", "label": { "ar": "التحية", "en": "Greeting" }, "default": "Hello", "required": true },
        { "key": "enabled", "type": "toggle", "label": "Enabled", "default": true },
        { "key": "color", "type": "color", "label": "Colour", "default": "#E3A23B" },
        { "key": "size", "type": "select", "label": "Size", "options": { "s": "Small", "l": "Large" }, "default": "s" }
    ]
}
```

الأنواع: `text` و`textarea` و`toggle` و`select` و`number` و`color` و`email` و`url` و`password`، مع `help` و`required` اختيارياً. في `help` يصبح `{site_url}` عنوان الموقع، و`{value}` القيمة الحالية للحقل. تُقرأ القيم بـ `$this->setting('greeting')`. تُحفظ حقول `password` مشفّرة، ويعيدها `setting()` بعد فك التشفير.

يمكن تقسيم النموذج الطويل تحت عناوين: أضف `"sections": { "sending": { "label": { "ar": "الإرسال", "en": "Sending" } } }` بجانب `fields`، و`"section": "sending"` في كل حقل ينتمي إليه. تأتي الحقول التي لا قسم لها أولاً.

الإضافة التي تستخدم مفتاح Anthropic الخاص بالموقع (`App\Core\Ai\Connection`) تعلن ذلك في `register()` بـ `Hooks::filter('ai.in_use', fn () => true);`. تظهر الإعدادات ← الذكاء الاصطناعي ما دامت إضافة مفعّلة تفعل ذلك، أو ما دام هناك مفتاح محفوظ.

## المسارات

يُحمَّل `routes.php` بمجموعة الوسائط `web`:

```php
Route::get('/my-plugin/feed', fn () => response()->json([...]))->name('my-plugin.feed');
```

مسارات الإضافات مقدَّمة على روابط صفحات قلم.

يُحمَّل `api.php` بوسائط الواجهة البرمجية تحت `/api/v1/plugins/{slug}`، وتأخذ أسماء المسارات البادئة `api.plugins.{slug}.`. احمِ نقاط الكتابة بـ `->middleware(['auth:sanctum', 'ability:content:write'])`. راجع [مرجع الواجهة البرمجية](api.md).

## قاعدة البيانات

ضع ترحيلات Laravel العادية في `database/migrations/`. تعمل عند التفعيل وعند تحديث قلم أو الإضافة، ويُتراجع عنها عند الحذف. ابدأ أسماء الجداول باسم إضافتك المختصر. استخدم منشئ المخطط أو Eloquent، ولا تستخدم أبداً SQL مبنياً من مدخلات المستخدم.

## صفحات لوحة التحكم

أعد أصناف صفحات Filament أو مواردها من `adminPages()` و`adminResources()`. استخدم `protected string $view = 'my-plugin::page';` لقوالب Blade من `resources/views`. وتحقق من الصلاحيات في `canAccess()`.

## كتل المحرر

أعد من `editorBlocks()` أصنافاً ترث `Filament\Forms\Components\RichEditor\RichContentCustomBlock`. الأصناف نفسها تعرض الكتلة في الموقع. هرّب كل مدخلات المستخدم في `toHtml()`.

## أجزاء القوالب وصفحاتها

```php
public function partials(): array
{
    return ['footer' => 'banner.twig'];
}
```

يُعرض `templates/banner.twig` حيث يستدعي القالب `{{ hook('footer') }}`، داخل بيئة Twig المعزولة نفسها. مرّر البيانات إليه عبر الفلتر `theme.context`.

لعرض صفحة كاملة من إضافتك داخل القالب المفعّل:

```php
use App\Http\Controllers\FrontendController;
use App\Themes\ThemeRenderer;

FrontendController::bootLocale();

return app(ThemeRenderer::class)->render(['@my-plugin/page'], ['seo' => ['title' => 'My page'], 'items' => $items]);
```

يمكن لـ `templates/page.twig` أن يستخدم `{% extends 'layout.twig' %}` ويملأ `{% block content %}`. مرّر مصفوفات عادية: قوالب القالب لا تستطيع استدعاء دوال على الكائنات. ولمقالة واحدة من نوع خاص بك، يبني `FrontendController::seoFor($post)` مصفوفة SEO نفسها التي يستخدمها النظام.

## المهام المجدولة

```php
public function schedule(Schedule $schedule): void
{
    $schedule->call(fn () => …)->daily()->name('my-plugin:cleanup')->withoutOverlapping();
}
```

تعمل هذه من مهمة Cron الوحيدة في قلم (أو من مشغّل المهام المجدولة في حاوية Docker). أعطِ المهمة دائماً اسماً بـ `name()`.

## الاختبار

تستخدم اختبارات الإضافات Pest وحالة الاختبار الخاصة بقلم:

```php
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(fn () => expect(app(PluginManager::class)->activate('my-plugin'))->toBe([]));

it('adds the notice', function () {
    // …
});
```

شغّلها من مجلد قلم بالأمر `vendor/bin/pest plugins/my-plugin/tests`.

## الأخطاء وتتبّعها

- الاستثناء داخل `register()` أو `boot()` يعطّل الإضافة. والخطأ القاتل يُكتشف في الطلب التالي ويؤدي إلى الشيء نفسه. والاستثناء داخل `activate()` يوقف التفعيل. تعرض صفحة الإضافات الرسالة مع الملف والسطر داخل إضافتك، مثل `src/Plugin.php · line 42`.
- الاستثناء داخل مستمع لخطّاف يُسجَّل على الإضافة، وتبقى الإضافة مفعّلة، وتعرضه صفحة الإضافات باللون الكهرماني. تحتفظ أغلب الفلاتر بقيمتها السابقة، وبعضها يعود إلى القيمة الآمنة (راجع [مرجع الخطافات](hooks.md)).
- يعرض `php artisan qalam:doctor` الإضافات المعطّلة والمتعثّرة مع الملف والسطر نفسيهما، ومع نصائح.
- `QALAM_SAFE_MODE=true` في `.env` يوقف كل الإضافات مؤقتاً، لتصل إلى لوحة التحكم بعد أن تعطّل إضافة الموقع.
- **تتبّع الخطافات** يعرض للمديرين لوحة أسفل كل صفحة وكل شاشة في لوحة التحكم: كل خطّاف عمل، وعدد مرات عمله، وعدد مستمعيه، والوقت الذي استغرقته كل إضافة. شغّله من **النظام ← الصيانة والأدوات ← معلومات النظام**، أو بـ `QALAM_HOOK_DEBUG=true`. يبطئ الصفحات قليلاً، فأوقفه عند الانتهاء.

## التحزيم والنشر

اضغط مجلد الإضافة في ملف ZIP (بحيث يكون `my-plugin/plugin.json` في أعلاه) وارفعه من **النظام ← الإضافات والمتجر ← الإضافات ← رفع إضافة (ZIP)** (للمدير فقط)، أو شغّل `php artisan qalam:plugin:install path/to/my-plugin.zip`. رفع إصدار أحدث يرقّيها ويعيد تشغيل الترحيلات إن كانت مفعّلة. الحد 60 ميغابايت بعد فك الضغط، وتُرفض المسارات خارج المجلد والروابط الرمزية.

لمشاركتها مع كل مواقع قلم، راجع [النشر في المتجر](publishing.md). وقبل النشر اقرأ [الأمان للمطوّرين](security.md).
