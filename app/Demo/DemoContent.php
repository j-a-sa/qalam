<?php

declare(strict_types=1);

namespace App\Demo;

use App\Core\Cache\PageCache;
use App\Core\Content\BulkContent;
use App\Core\Media\ImageProcessor;
use App\Core\Settings\Settings;
use App\Models\Category;
use App\Models\Media;
use App\Models\Menu;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DemoContent
{
    public const FEATURES = ['qalam-security', 'qalam-seo', 'qalam-cache', 'qalam-cookie-consent'];

    private array $covers = [];

    private array $categories = [];

    private array $tags = [];

    private array $posts = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly ImageProcessor $images,
    ) {}

    public function wipe(): void
    {
        DB::transaction(function () {
            Post::query()->withoutGlobalScopes()->forceDelete();
            Menu::query()->delete();
            Category::query()->delete();
            Tag::query()->delete();
            User::query()->whereDoesntHave('roles', fn ($q) => $q->where('name', 'admin'))->delete();
        });

        Media::query()->get()->each->delete();
        File::deleteDirectory(Storage::disk('uploads')->path('demo'));
    }

    public function seed(): array
    {
        return BulkContent::run(fn () => $this->seedContent());
    }

    private function seedContent(): array
    {
        $author = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'admin'))->orderBy('id')->first();
        $demo = $this->demoUser();

        $this->settings();
        $this->drawCovers($author);
        $this->taxonomies();
        $this->articles($author, $demo);
        $this->pages($author);
        $this->menus();
        $features = $this->features();

        app(PageCache::class)->flush();

        return [
            'posts' => Post::query()->where('type', Post::TYPE_POST)->count(),
            'pages' => Post::query()->where('type', Post::TYPE_PAGE)->count(),
            'media' => Media::query()->count(),
            'categories' => Category::query()->count(),
            'tags' => Tag::query()->count(),
            'menus' => Menu::query()->count(),
            'demo_user' => $demo?->email,
            'features' => implode(', ', $features),
        ];
    }

    private function demoUser(): ?User
    {
        if (! config('qalam.demo.enabled')) {
            return null;
        }

        $user = $this->demoAccount(config('qalam.demo.email'), config('qalam.demo.password'), 'زائر تجريبي', 'editor');
        $this->demoAccount(config('qalam.demo.admin_email'), config('qalam.demo.admin_password'), 'مدير تجريبي', 'admin');

        return $user;
    }

    /** Creates or restores a shared demo login, undoing anything a visitor may have changed on it. */
    private function demoAccount(string $email, string $password, string $name, string $role): User
    {
        $user = User::query()->updateOrCreate(['email' => $email], ['name' => $name, 'password' => $password, 'locale' => 'ar']);
        $user->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save();
        $user->syncRoles([$role]);

        return $user;
    }

    /** @return list<string> the built-in features the demo shows switched on */
    private function features(): array
    {
        $plugins = app(PluginManager::class);
        $on = [];

        foreach (self::FEATURES as $slug) {
            if (! $plugins->manifest($slug)) {
                continue;
            }

            if ($plugins->isActive($slug) || $plugins->activate($slug) === []) {
                $on[] = $slug;
            }
        }

        return $on;
    }

    private function settings(): void
    {
        $this->settings->setMany([
            'general.site_title' => 'قلم — الموقع التجريبي',
            'general.tagline' => 'جرّب نظام إدارة المحتوى العربي أولاً',
            'general.default_locale' => 'ar',
            'languages.enabled' => ['ar', 'en'],
            'datetime.calendar' => 'both',
            'datetime.preset' => 'long',
            'datetime.time_format' => '12',
            'datetime.numerals' => 'western',
            'datetime.timezone' => 'Asia/Riyadh',
            'datetime.first_day_of_week' => 'sunday',
            'seo.meta_description' => 'موقع تجريبي لنظام قلم: مقالات وصفحات وتصنيفات وتاريخ هجري وقوالب وإضافات.',
            'seo.allow_indexing' => false,
            'reading.front_page' => 'posts',
        ]);
    }

    private function drawCovers(?User $author): void
    {
        $alts = [
            ['ar' => 'برج المملكة في الرياض وقت الغروب', 'en' => 'Kingdom Centre in Riyadh at sunset'],
            ['ar' => 'زخارف وخط عربي على جدار مسجد', 'en' => 'Arabic calligraphy and ornament on a mosque wall'],
            ['ar' => 'يد تكتب في دفتر بجانب فنجان قهوة', 'en' => 'A hand writing in a notebook beside a coffee cup'],
            ['ar' => 'مكتب عليه حاسوب محمول وشاشة', 'en' => 'A desk with a laptop and a monitor'],
            ['ar' => 'شيفرة برمجية على شاشة', 'en' => 'Code on a screen'],
            ['ar' => 'حاسوب محمول بجانب كوب قهوة', 'en' => 'A laptop beside a coffee mug'],
            ['ar' => 'خزانة خوادم في مركز بيانات', 'en' => 'A server rack in a data centre'],
            ['ar' => 'كابلات شبكة متصلة بالخوادم', 'en' => 'Network cables connected to servers'],
            ['ar' => 'برج المملكة في الرياض بسماء وردية', 'en' => 'Kingdom Centre in Riyadh under a pink sky'],
            ['ar' => 'مخطوطة عربية قديمة بالخط الكوفي', 'en' => 'An old Arabic manuscript in Kufic script'],
        ];

        $disk = Storage::disk('uploads');
        File::ensureDirectoryExists($disk->path('demo'));

        foreach ($alts as $i => $alt) {
            $path = 'demo/cover-'.($i + 1).'.jpg';
            $photo = resource_path('demo-images/cover-'.($i + 1).'.jpg');
            is_file($photo) ? copy($photo, $disk->path($path)) : CoverArt::render($disk->path($path), $i + 7);

            $media = Media::query()->create([
                'disk' => 'uploads',
                'path' => $path,
                'filename' => basename($path),
                'original_name' => basename($path),
                'mime' => 'image/jpeg',
                'size' => (int) filesize($disk->path($path)),
                'alt' => $alt,
                'caption' => null,
                'uploaded_by' => $author?->id,
            ]);

            $this->images->process($media);
            $this->covers[] = $media->fresh();
        }
    }

    private function taxonomies(): void
    {
        foreach ([
            'ar' => ['news' => 'أخبار قلم', 'guides' => 'أدلة الاستخدام', 'design' => 'التصميم والقوالب', 'dev' => 'التطوير والإضافات', 'business' => 'ريادة الأعمال'],
            'en' => ['news' => 'News', 'guides' => 'Guides', 'design' => 'Design', 'dev' => 'Development'],
        ] as $locale => $items) {
            foreach ($items as $key => $name) {
                $this->categories[$locale][$key] = Category::query()->create([
                    'locale' => $locale,
                    'name' => $name,
                    'slug' => $locale === 'en' ? Str::slug($name) : null,
                    'description' => null,
                ]);
            }
        }

        foreach ([
            'ar' => ['hijri' => 'التاريخ الهجري', 'seo' => 'محركات البحث', 'security' => 'الأمان', 'hosting' => 'الاستضافة', 'rtl' => 'من اليمين لليسار', 'twig' => 'Twig'],
            'en' => ['hijri' => 'Hijri', 'themes' => 'Themes', 'plugins' => 'Plugins', 'rtl' => 'RTL'],
        ] as $locale => $items) {
            foreach ($items as $key => $name) {
                $this->tags[$locale][$key] = Tag::query()->create([
                    'locale' => $locale,
                    'name' => $name,
                    'slug' => $locale === 'en' || $key === 'twig' ? Str::slug($name) : null,
                ]);
            }
        }
    }

    private function articles(?User $author, ?User $demo): void
    {
        $cover = fn (int $i) => $this->covers[$i % count($this->covers)];
        $groups = ['welcome' => (string) Str::ulid(), 'hijri' => (string) Str::ulid(), 'themes' => (string) Str::ulid(), 'plugins' => (string) Str::ulid()];

        $articles = [
            [
                'locale' => 'ar', 'group' => 'welcome', 'days' => 1, 'cover' => 0, 'cats' => ['news'], 'tags' => ['rtl'],
                'title' => 'مرحباً بك في قلم',
                'excerpt' => 'نظام إدارة محتوى صُمّم للعربية أولاً، ويعمل على الاستضافة المشتركة دون تعقيد. هذه جولة سريعة في الموقع التجريبي.',
                'content' => Doc::make(
                    Doc::p('أهلاً بك في الموقع التجريبي لـ', '**قلم**', '. كل ما تراه هنا — المقالات والصفحات والقوائم والصور — أُنشئ من لوحة التحكم دون سطر برمجي واحد.'),
                    Doc::h(2, 'ماذا يمكنك أن تجرّب؟'),
                    Doc::ul(
                        'تصفّح المقالات بالعربية والإنجليزية، ولاحظ أن اتجاه كل مقالة يتبع لغتها.',
                        'انظر إلى التواريخ: تظهر بالهجري (أم القرى) والميلادي معاً.',
                        'ابحث عن «اضافه» بلا همزة، وستجد «إضافة» — البحث يفهم العربية.',
                        'ادخل لوحة التحكم بحساب الزائر واكتب مقالتك الأولى.',
                    ),
                    Doc::h(2, 'لماذا قلم؟'),
                    Doc::p('معظم أنظمة إدارة المحتوى بُنيت للإنجليزية ثم أُضيفت إليها العربية لاحقاً. في قلم بدأنا من العربية: الواجهة من اليمين لليسار، والروابط العربية مدعومة، والتقويم الهجري جزء من النظام لا إضافة خارجية.'),
                    Doc::quote('موقعك العربي، باحتراف ومن دون تعقيد.'),
                    Doc::p('يُعاد ضبط هذا الموقع تلقائياً كل ليلة، فجرّب كما تشاء.'),
                ),
            ],
            [
                'locale' => 'ar', 'group' => 'hijri', 'days' => 3, 'cover' => 1, 'cats' => ['guides'], 'tags' => ['hijri'],
                'title' => 'التاريخ الهجري في قلم: أم القرى والميلادي معاً',
                'excerpt' => 'اختر التقويم الذي يناسب جمهورك: هجري أو ميلادي أو كلاهما، مع أرقام عربية أو لاتينية.',
                'content' => Doc::make(
                    Doc::p('من ', '**الإعدادات ← التاريخ والوقت**', ' تختار طريقة عرض التواريخ في موقعك كله، وتظهر لك معاينة مباشرة قبل الحفظ.'),
                    Doc::h(2, 'الخيارات المتاحة'),
                    Doc::ul(
                        'التقويم: هجري (أم القرى)، أو ميلادي، أو الاثنان معاً.',
                        'الأرقام: عربية (١٢٣) أو لاتينية (123).',
                        'صيغة الوقت: 12 أو 24 ساعة.',
                        'المنطقة الزمنية: الرياض افتراضياً.',
                        'أول أيام الأسبوع: الأحد أو السبت أو الاثنين.',
                    ),
                    Doc::h(2, 'للمطوّرين'),
                    Doc::p('تستخدم القوالب والإضافات دالة واحدة لعرض التاريخ حسب إعدادات الموقع:'),
                    Doc::code("{{ qalam_date(post.published_at) }}\n{{ qalam_date(post.published_at, 'short') }}", 'twig'),
                    Doc::p('بهذا يبقى شكل التاريخ موحداً في كل مكان، ويتغيّر من الإعدادات دون تعديل القالب.'),
                ),
            ],
            [
                'locale' => 'ar', 'group' => null, 'days' => 5, 'cover' => 2, 'cats' => ['guides'], 'tags' => ['rtl'],
                'title' => 'كيف تكتب مقالتك الأولى',
                'excerpt' => 'من «المقالات ← إضافة» إلى النشر أو الجدولة: خطوات بسيطة لنشر أول مقالة على موقعك.',
                'content' => Doc::make(
                    Doc::p('محرر قلم محرر كتل: كل فقرة أو عنوان أو قائمة أو صورة كتلة مستقلة يمكنك تحريكها وتنسيقها.'),
                    Doc::h(2, 'الخطوات'),
                    Doc::ol(
                        'افتح لوحة التحكم ثم «المقالات» واضغط «إضافة».',
                        'اكتب العنوان، وسيُنشأ الرابط تلقائياً بالعربية.',
                        'اكتب المحتوى، وأضف صورة بارزة ونصاً بديلاً لها.',
                        'اختر التصنيفات والوسوم.',
                        'انشر الآن، أو حدّد موعداً لاحقاً وسينشرها قلم تلقائياً.',
                    ),
                    Doc::h(2, 'سجل المراجعات'),
                    Doc::p('يحتفظ قلم بآخر 20 نسخة من كل مقالة. إن أخطأت في تعديل، استرجع أي نسخة سابقة بنقرة.'),
                    Doc::image($this->covers[2]->url('large'), id: $this->covers[2]->variants['large']['path'] ?? $this->covers[2]->path, alt: 'مثال على صورة داخل المقالة'),
                    Doc::p('تُنشأ أحجام الصورة المصغّرة والمتوسطة والكبيرة تلقائياً عند الرفع، فيبقى موقعك سريعاً.'),
                ),
            ],
            [
                'locale' => 'ar', 'group' => 'themes', 'days' => 8, 'cover' => 3, 'cats' => ['design'], 'tags' => ['twig', 'rtl'],
                'title' => 'غيّر شكل موقعك دون كتابة كود',
                'excerpt' => 'قوالب جاهزة لكل نشاط، ومُخصِّص يغيّر الألوان والخطوط مع معاينة مباشرة، وقوالب فرعية تحفظ تعديلاتك عند التحديث.',
                'content' => Doc::make(
                    Doc::p('من ', '**المظهر ← القالب والتخصيص**', ' تغيّر ألوان موقعك وخطوطه وترى النتيجة فوراً قبل الحفظ.'),
                    Doc::h(2, 'قوالب آمنة'),
                    Doc::p('قوالب قلم مكتوبة بـ Twig وتعمل في بيئة معزولة: لا يمكن لقالب أن ينفّذ PHP أو يقرأ ملفات الخادم. لذلك يمكنك تجربة القوالب من المتجر بثقة.'),
                    Doc::h(2, 'القوالب الفرعية'),
                    Doc::p('إن أردت تعديل قالب، أنشئ قالباً فرعياً يرث منه. عند تحديث القالب الأصلي تبقى تعديلاتك كما هي.'),
                    Doc::h(2, 'قالب لكل نشاط'),
                    Doc::p('لا تبدأ من صفحة فارغة. في متجر قلم قوالب مجانية مصمّمة لأنشطة محددة، تختار منها ما يناسبك ثم تغيّر ألوانه وخطوطه:'),
                    Doc::ul(
                        'عقار: للمكاتب العقارية والمطورين، بواجهة بحث وبطاقات عروض.',
                        'ميزان: لمكاتب المحاماة والاستشارات والمحاسبة.',
                        'منارة: للمساجد وحلقات تحفيظ القرآن.',
                        'نُزل: للفنادق والشاليهات والاستراحات.',
                        'بناء: لشركات المقاولات والصيانة.',
                        'جمال: للصالونات ومراكز التجميل.',
                        'براعم: للمدارس ورياض الأطفال.',
                        'رسمي: للجهات الحكومية والجمعيات.',
                        'ملتقى: للمؤتمرات والفعاليات.',
                        'معرض: لمعارض السيارات وشركات التأجير.',
                        'حبر: للكتّاب والمدونات الشخصية.',
                        'صفحة: صفحة هبوط واحدة لمنتج أو حملة.',
                    ),
                    Doc::p('ومعها قوالب للشركات والمتاجر والمطاعم والعيادات والجمعيات الخيرية والدورات والصحف.'),
                    Doc::quote('كل قالب في قلم يعمل بالعربية والإنجليزية معاً، من اليمين لليسار ومن اليسار لليمين.'),
                ),
            ],
            [
                'locale' => 'ar', 'group' => 'plugins', 'days' => 11, 'cover' => 4, 'cats' => ['dev'], 'tags' => ['security'],
                'title' => 'الإضافات ومتجر قلم',
                'excerpt' => 'وسّع موقعك بإضافات مجانية من المتجر، تُراجَع وتُوقَّع قبل نشرها، وتُثبَّت بنقرة.',
                'content' => Doc::make(
                    Doc::p('الإضافات تضيف ميزات جديدة دون المساس بملفات النظام: نماذج تواصل، أزرار واتساب، إحصاءات، وغيرها.'),
                    Doc::h(2, 'جديد: الإعلانات والعروض'),
                    Doc::p('إضافة «الإعلانات والعروض» تعرض العقارات أو السيارات أو أي عروض بالسعر والمساحة والمدينة والحي والموقع على الخريطة، مع بحث وتصفية وصفحة لكل عرض وأزرار تواصل بالواتساب والهاتف. وتعمل مباشرة مع قالبَي «عقار» و«معرض».'),
                    Doc::h(2, 'الوضع الآمن'),
                    Doc::p('إذا تسبّبت إضافة في خطأ، يوقفها قلم تلقائياً ويستمر موقعك في العمل، ثم يخبرك بما حدث في لوحة التحكم.'),
                    Doc::h(2, 'متجر قلم'),
                    Doc::ul(
                        'كل الإضافات والقوالب مجانية حالياً.',
                        'تُفحص كل حزمة وتُراجَع يدوياً قبل نشرها.',
                        'تُوقَّع الحزم رقمياً، ويرفض قلم أي حزمة لا يتطابق توقيعها.',
                        'التحديثات تظهر في لوحة التحكم وتُثبَّت بنقرة.',
                    ),
                    Doc::p('هل أنت مطوّر؟ انشر إضافتك من بوابة المطوّرين على qalamcms.com/developer.'),
                ),
            ],
            [
                'locale' => 'ar', 'group' => null, 'days' => 14, 'cover' => 5, 'cats' => ['guides'], 'tags' => ['seo'],
                'title' => 'خمس خطوات لتحسين ظهور موقعك في محركات البحث',
                'excerpt' => 'وسوم الوصف وخريطة الموقع والروابط العربية والنص البديل للصور: أساسيات يجهّزها قلم لك.',
                'content' => Doc::make(
                    Doc::p('يجهّز قلم أساسيات تحسين محركات البحث تلقائياً، وتبقى عليك خمس عادات بسيطة:'),
                    Doc::ol(
                        'اكتب عنواناً واضحاً يصف المقالة.',
                        'أضف وصفاً مختصراً (Meta description) من تبويب «محركات البحث» في المقالة.',
                        'استخدم صورة بارزة بنص بديل يصفها.',
                        'اربط مقالاتك ببعضها بروابط داخلية.',
                        'انشر بانتظام.',
                    ),
                    Doc::h(2, 'ما يفعله قلم تلقائياً'),
                    Doc::ul('خريطة موقع ‎/sitemap.xml', 'ملف ‎/robots.txt', 'وسوم Open Graph للمشاركة على الشبكات الاجتماعية', 'روابط عربية مقروءة'),
                ),
            ],
            [
                'locale' => 'ar', 'group' => null, 'days' => 18, 'cover' => 6, 'cats' => ['business'], 'tags' => ['hosting'],
                'title' => 'لماذا تكفي الاستضافة المشتركة لمعظم المواقع؟',
                'excerpt' => 'مع التخزين المؤقت الكامل للصفحات، يخدم قلم آلاف الزيارات من استضافة اقتصادية.',
                'content' => Doc::make(
                    Doc::p('كثير من أصحاب المواقع يدفعون مقابل خوادم لا يحتاجونها. قلم صُمّم ليعمل بكفاءة على الاستضافة المشتركة.'),
                    Doc::h(2, 'كيف؟'),
                    Doc::ul(
                        'تخزين مؤقت كامل للصفحات يُخدم قبل تحميل التطبيق.',
                        'لا يحتاج Redis ولا صلاحيات root.',
                        'مهمة Cron واحدة تكفي لكل المهام المجدولة.',
                        'صور بأحجام متعددة تُنشأ عند الرفع.',
                    ),
                    Doc::p('والنتيجة: موقع سريع بتكلفة منخفضة، يمكنك ترقيته لاحقاً عند الحاجة.'),
                ),
            ],
            [
                'locale' => 'ar', 'group' => null, 'days' => 22, 'cover' => 7, 'cats' => ['news'], 'tags' => ['security'],
                'title' => 'الأمان أولاً: المصادقة الثنائية والأدوار والتحديثات الموقّعة',
                'excerpt' => 'ثلاث طبقات تحمي موقعك: تسجيل دخول بخطوتين، صلاحيات حسب الدور، وتحديثات لا تُثبَّت إلا إذا كان توقيعها صحيحاً.',
                'content' => Doc::make(
                    Doc::h(2, 'المصادقة الثنائية'),
                    Doc::p('فعّلها من ملفك الشخصي باستخدام أي تطبيق مصادقة، واحتفظ برموز الاسترداد في مكان آمن.'),
                    Doc::h(2, 'الأدوار'),
                    Doc::ul('المدير: كل الصلاحيات.', 'المحرر: المحتوى والوسائط والقوائم.', 'الكاتب: مقالاته فقط.'),
                    Doc::h(2, 'تحديثات موقّعة'),
                    Doc::p('قبل تثبيت أي تحديث يأخذ قلم نسخة احتياطية، ويتحقق من التوقيع الرقمي، ويسترجع النسخة السابقة تلقائياً إن فشل شيء.'),
                ),
            ],
            [
                'locale' => 'en', 'group' => 'welcome', 'days' => 1, 'cover' => 8, 'cats' => ['news'], 'tags' => ['rtl'],
                'title' => 'Welcome to Qalam',
                'excerpt' => 'An Arabic-first CMS that runs on shared hosting without the complexity. Here is a quick tour of the demo site.',
                'content' => Doc::make(
                    Doc::p('Welcome to the ', '**Qalam**', ' demo. Everything here — posts, pages, menus and images — was created from the dashboard without writing code.'),
                    Doc::h(2, 'Things to try'),
                    Doc::ul(
                        'Switch between Arabic and English posts; each post keeps its own direction.',
                        'Look at the dates: Hijri (Umm al-Qura) and Gregorian side by side.',
                        'Sign in with the demo account and write your first post.',
                    ),
                    Doc::p('This site resets every night, so feel free to experiment.'),
                ),
            ],
            [
                'locale' => 'en', 'group' => 'hijri', 'days' => 3, 'cover' => 9, 'cats' => ['guides'], 'tags' => ['hijri'],
                'title' => 'Hijri and Gregorian dates in Qalam',
                'excerpt' => 'Choose Hijri, Gregorian or both, with Arabic or Latin numerals, from one settings page.',
                'content' => Doc::make(
                    Doc::p('Under ', '**Settings → Date & time**', ' you pick how dates appear across the whole site, with a live preview.'),
                    Doc::p('Themes and plugins use one helper, so every date follows your settings:'),
                    Doc::code('{{ qalam_date(post.published_at) }}', 'twig'),
                ),
            ],
            [
                'locale' => 'en', 'group' => 'themes', 'days' => 8, 'cover' => 3, 'cats' => ['design'], 'tags' => ['themes'],
                'title' => 'Change your design without code',
                'excerpt' => 'The customizer changes colours and fonts with a live preview; child themes keep your changes safe.',
                'content' => Doc::make(
                    Doc::p('Qalam themes are sandboxed Twig templates: they cannot run PHP or read server files, so themes from the marketplace are safe to try.'),
                    Doc::h(2, 'A theme for every kind of site'),
                    Doc::p('The marketplace has free themes built for specific sectors: real estate, law and consulting firms, mosques and Quran schools, hotels and chalets, contractors, salons, schools and nurseries, government bodies and associations, conferences, car showrooms, personal blogs and one-page landing sites, alongside themes for companies, shops, restaurants, clinics, charities, courses and newspapers.'),
                    Doc::p('Every theme works in Arabic and English, right-to-left and left-to-right.'),
                ),
            ],
            [
                'locale' => 'en', 'group' => 'plugins', 'days' => 11, 'cover' => 4, 'cats' => ['dev'], 'tags' => ['plugins'],
                'title' => 'Plugins and the Qalam Marketplace',
                'excerpt' => 'Free plugins, reviewed and digitally signed, installed with one click.',
                'content' => Doc::make(
                    Doc::p('If a plugin throws an error, safe mode pauses it and your site keeps running.'),
                    Doc::p('New: the Listings plugin shows properties, cars or any offers with price, area, city, district and map location, plus search, filters, a page per listing and contact buttons. It works out of the box with the Aqar and Maarid themes.'),
                    Doc::p('Developers can publish plugins and themes at qalamcms.com/developer.'),
                ),
            ],
        ];

        foreach ($articles as $i => $article) {
            $post = Post::query()->create([
                'type' => Post::TYPE_POST,
                'locale' => $article['locale'],
                'translation_group' => $article['group'] ? $groups[$article['group']] : null,
                'title' => $article['title'],
                'excerpt' => $article['excerpt'],
                'content' => $article['content'],
                'status' => Post::PUBLISHED,
                'published_at' => now()->subDays($article['days'])->setTime(9 + $i % 8, ($i * 7) % 60),
                'author_id' => $author?->id,
                'featured_media_id' => $cover($article['cover'])->id,
                'meta_description' => $article['excerpt'],
            ]);

            $post->categories()->sync(array_map(fn (string $key) => $this->categories[$article['locale']][$key]->id, $article['cats']));
            $post->tags()->sync(array_map(fn (string $key) => $this->tags[$article['locale']][$key]->id, $article['tags']));
            $this->posts[$article['locale']][] = $post;
        }

        Post::query()->create([
            'type' => Post::TYPE_POST,
            'locale' => 'ar',
            'title' => 'مقالة مجدولة: إصدار قادم من قلم',
            'excerpt' => 'مثال على مقالة مجدولة تُنشر تلقائياً في موعدها.',
            'content' => Doc::make(Doc::p('ستُنشر هذه المقالة تلقائياً في الموعد المحدد.')),
            'status' => Post::SCHEDULED,
            'published_at' => now()->addDays(3)->setTime(10, 0),
            'author_id' => $author?->id,
            'featured_media_id' => $cover(1)->id,
        ]);

        Post::query()->create([
            'type' => Post::TYPE_POST,
            'locale' => 'ar',
            'title' => 'مسودة: أفكار لمقالات قادمة',
            'excerpt' => 'مثال على مسودة لا تظهر للزوار.',
            'content' => Doc::make(Doc::ul('دليل القوالب الفرعية', 'مقارنة بين التقويمين', 'قصص نجاح')),
            'status' => Post::DRAFT,
            'author_id' => $demo?->id ?? $author?->id,
        ]);
    }

    private function pages(?User $author): void
    {
        $about = (string) Str::ulid();
        $contact = (string) Str::ulid();

        $pages = [
            ['ar', $about, 'عن قلم', 'about-ar', Doc::make(
                Doc::p('قلم نظام إدارة محتوى عربي أولاً من ', '**جمعة الأعمال**', '، صُمّم ليعمل على الاستضافة المشتركة ويخدم المواقع العربية والثنائية اللغة.'),
                Doc::h(2, 'مبادئنا'),
                Doc::ul('العربية أولاً في كل تفصيل.', 'مجاني بالكامل، ومحتواك ملكك دائماً.', 'بساطة في التثبيت والتحديث.', 'أمان افتراضي دون إعدادات معقدة.'),
            )],
            ['en', $about, 'About Qalam', 'about', Doc::make(
                Doc::p('Qalam is an Arabic-first CMS by ', '**Jumaat Alamal**', ', built for shared hosting and bilingual websites.'),
                Doc::ul('Arabic first, in every detail.', 'Completely free, and your content is always yours.', 'Simple to install and update.', 'Secure by default.'),
            )],
            ['ar', $contact, 'اتصل بنا', 'contact-ar', Doc::make(
                Doc::p('للاستفسارات والدعم: ', '**qalam@j-a.sa**'),
                Doc::p('للمطوّرين الراغبين في نشر إضافاتهم وقوالبهم: qalamcms.com/developer'),
            )],
            ['en', $contact, 'Contact', 'contact', Doc::make(
                Doc::p('Questions and support: ', '**qalam@j-a.sa**'),
                Doc::p('Developers can publish plugins and themes at qalamcms.com/developer.'),
            )],
            ['ar', null, 'سياسة الخصوصية', 'privacy', Doc::make(
                Doc::p('هذا موقع تجريبي. لا نجمع بيانات شخصية من الزوار، ويُعاد ضبط المحتوى كل ليلة.'),
            )],
        ];

        foreach ($pages as $i => [$locale, $group, $title, $slug, $content]) {
            $this->posts['pages'][$slug] = Post::query()->create([
                'type' => Post::TYPE_PAGE,
                'locale' => $locale,
                'translation_group' => $group,
                'title' => $title,
                'slug' => $locale === 'ar' && ! str_starts_with($slug, 'privacy') ? null : $slug,
                'content' => $content,
                'status' => Post::PUBLISHED,
                'published_at' => now()->subDays(30),
                'author_id' => $author?->id,
                'menu_order' => $i,
            ]);
        }
    }

    private function menus(): void
    {
        $page = fn (string $slug) => $this->posts['pages'][$slug];

        $menus = [
            ['primary', 'ar', [
                ['custom', null, 'الرئيسية', '/'],
                ['category', $this->categories['ar']['guides']->id, null, null],
                ['category', $this->categories['ar']['design']->id, null, null],
                ['page', $page('about-ar')->id, null, null],
                ['page', $page('contact-ar')->id, null, null],
            ]],
            ['primary', 'en', [
                ['custom', null, 'Home', '/'],
                ['category', $this->categories['en']['guides']->id, null, null],
                ['page', $page('about')->id, null, null],
                ['page', $page('contact')->id, null, null],
            ]],
            ['footer', 'ar', [
                ['page', $page('privacy')->id, null, null],
                ['custom', null, 'متجر قلم', 'https://qalamcms.com/market'],
                ['custom', null, 'qalamcms.com', 'https://qalamcms.com'],
            ]],
            ['footer', 'en', [
                ['custom', null, 'Marketplace', 'https://qalamcms.com/market'],
                ['custom', null, 'qalamcms.com', 'https://qalamcms.com'],
            ]],
        ];

        foreach ($menus as [$location, $locale, $items]) {
            $menu = Menu::query()->create(['name' => ($location === 'primary' ? 'القائمة الرئيسية' : 'التذييل').' ('.$locale.')', 'location' => $location, 'locale' => $locale]);

            foreach ($items as $sort => [$type, $target, $label, $url]) {
                $menu->items()->create([
                    'sort' => $sort,
                    'type' => $type,
                    'target_id' => $target,
                    'label' => $label,
                    'url' => $url,
                    'open_new_tab' => $url !== null && str_starts_with($url, 'http'),
                ]);
            }
        }
    }
}
