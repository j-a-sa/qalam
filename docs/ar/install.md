---
title: "تثبيت قلم"
description: "ثبّت قلم على استضافة cPanel المشتركة، أو عبر Docker، أو على جهازك للتطوير."
lang: ar
dir: rtl
slug: install
order: 20
---

# تثبيت قلم

يعمل قلم بالطريقة نفسها على الاستضافة المشتركة وفي Docker: لا يحتاج إلى Redis ولا Node ولا Supervisor ولا صلاحيات root.

## المتطلبات

- PHP ‏8.4 أو أحدث مع الإضافات: `pdo_mysql` و`mbstring` و`openssl` و`tokenizer` و`xml` و`ctype` و`json` و`fileinfo` و`curl` و`zip` و`intl`، و`gd` أو `imagick`
- MySQL ‏5.7+ أو MariaDB ‏10.3+
- مهمة Cron واحدة

يفحص المثبّت كل هذا نيابة عنك.

## استضافة cPanel المشتركة


### ١. اختيار إصدار PHP

من cPanel ← **Select PHP Version** (أو **MultiPHP Manager**) ← اختر **8.4** أو أحدث ← فعّل الإضافات المذكورة أعلاه (أغلبها مفعّل افتراضياً، وتأكد من `intl` و`zip` و`fileinfo`).

### ٢. إنشاء قاعدة البيانات

من cPanel ← **MySQL Databases**:

1. أنشئ قاعدة بيانات مثل `account_qalam`.
2. أنشئ مستخدماً بكلمة مرور قوية.
3. أضف المستخدم إلى القاعدة مع **All Privileges**.

احتفظ باسم القاعدة والمستخدم وكلمة المرور للخطوة الخامسة.

### ٣. رفع قلم

من cPanel ← **File Manager**:

- **الموقع الرئيسي:** افتح `public_html` وارفع `qalam-x.y.z.zip` ثم **Extract**. انقل محتويات مجلد `qalam` إلى `public_html` (أو فك الضغط فيه مباشرة). ملف `.htaccess` المرفق يوجّه كل الطلبات إلى `public/` ويحجب المجلدات الخاصة.
- **الأفضل (إن سمحت الاستضافة):** فك الضغط في `/home/account/qalam` ثم اجعل **Document Root** للنطاق هو `/home/account/qalam/public` من صفحة **Domains**.

### ٤. صلاحيات المجلدات

يجب أن تكون هذه المجلدات قابلة للكتابة (755 هو المعتاد في cPanel): `storage` و`bootstrap/cache` و`public/uploads` و`plugins` و`themes`. ينبهك المثبّت إن لم يكن أحدها كذلك.

### ٥. تشغيل المثبّت

افتح `https://your-domain.com/install` واتبع الخطوات:

1. فحص المتطلبات
2. قاعدة البيانات: الخادم `localhost` والمنفذ `3306` وبيانات الخطوة الثانية
3. اسم الموقع، ورابط الموقع (يبدأ بـ `https://`)، واللغة الافتراضية، وحساب المدير

لا يوجد مفتاح ترخيص ولا تسجيل. قلم مجاني ويعمل على أي نطاق.

### ٦. إضافة مهمة Cron

من cPanel ← **Cron Jobs** ← **Once Per Minute** (`* * * * *`):

```
cd /home/account/public_html && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

استخدم مسار مجلد قلم ومسار PHP الظاهر في صفحة Cron Jobs لدى استضافتك (مثل `/opt/cpanel/ea-php83/root/usr/bin/php`). هذه المهمة الواحدة تنشر المقالات المجدولة، وتعالج قائمة الانتظار، وتبحث عن التحديثات.

### ٧. شهادة HTTPS

من cPanel ← **SSL/TLS Status** ← شغّل **AutoSSL**. تأكد أن رابط الموقع في قلم يبدأ بـ `https://`.

### ٨. الانتقال إلى نطاق آخر

قلم غير مرتبط بنطاق. للانتقال من نطاق تجريبي (مثل `new.example.com`) إلى النطاق النهائي استخدم **الإعدادات ← تغيير النطاق** في لوحة التحكم، أو `php artisan qalam:change-domain https://example.com`. راجع [تغيير نطاق الموقع](change-domain.md).

### حل المشكلات

| المشكلة | الحل |
|---|---|
| صفحة بيضاء أو خطأ 500 | راجع `storage/logs/`. السبب غالباً إضافة PHP ناقصة أو صلاحيات مجلد. |
| يظهر المثبّت مرة أخرى | الملف `storage/app/qalam/installed.json` مفقود أو غير قابل للكتابة. |
| تعذّر الوصول إلى التحديثات أو سوق قلم | يبقى الموقع يعمل. تأكد أن الخادم يستطيع فتح `https://api.qalamcms.com`، ثم أعد المحاولة. |
| إضافة عطّلت الموقع | أضف `QALAM_SAFE_MODE=true` إلى `.env`، ثم أصلح الإضافة أو احذفها من لوحة التحكم. |
| المقالات المجدولة لا تُنشر | مهمة Cron غير موجودة أو تستخدم مسار PHP غير صحيح. |
| لا تعرف سبب المشكلة | شغّل `php artisan qalam:doctor`: يفحص الخادم وقاعدة البيانات وCron وقائمة الانتظار والكاش والتحديثات والإضافات، ويشرح كيف تصلح كل مشكلة. |

## Docker

تشغّل الصورة الرسمية قلم مع Apache وPHP 8.4، وبجانبها حاوية MariaDB. من مجلد قلم أنشئ `docker/.env` وفيه كلمة مرور لقاعدة البيانات (`QALAM_DB_PASSWORD=choose-a-long-random-password`)، ثم:

```
docker compose -f docker/compose.yaml --env-file docker/.env up -d
```

افتح http://localhost:8080/install واتبع الخطوات، مع خادم قاعدة البيانات `db`، واسم القاعدة والمستخدم `qalam`، وكلمة المرور التي اخترتها. تشغّل الحاوية المهام المجدولة بنفسها، فلا حاجة إلى مهمة Cron.

- ضع الحاوية خلف وكيل عكسي من أجل HTTPS، واضبط `QALAM_TRUSTED_PROXIES`.
- يحدّث قلم نفسه من **النظام ← التحديثات**، وتحفظ وحدة التخزين `qalam` الموقع بين تحديثات الصورة.
- الأمر `docker compose -f docker/compose.yaml exec qalam php artisan qalam:doctor` يفحص الحاوية.

يذكر `docker/README.md` كل الإعدادات ووسوم الصورة وطريقة إعداد بيئة التطوير.

## على جهازك (للتطوير)

للعمل على قلم أو على الإضافات أو القوالب:

1. ثبّت PHP 8.4+ مع الإضافات المذكورة أعلاه، وComposer، وMySQL أو MariaDB (يعمل Laravel Herd جيداً)، أو استخدم Docker كما في الأسفل.
2. انسخ المستودع وشغّل `composer install`، ثم ابنِ مظهر لوحة التحكم بالأمر `npm ci && npm run build` (يحتاج Node.js).
3. قدّم المجلد (عبر Herd أو `php artisan serve`) وافتح الموقع: يبدأ المثبّت.
4. أضف محتوى تجريبياً بالأمر `php artisan db:seed --class=DemoContentSeeder`.

باستخدام Docker بدل PHP المحلي:

```
composer install
docker compose -f docker/compose.dev.yaml up -d
```

يربط هذا مجلدك داخل الحاوية، فتظهر التغييرات فوراً. أضف `--profile mail` لتشغيل Mailpit، و`--profile vite` لتشغيل خادم تطوير Vite، واضبط `QALAM_XDEBUG=on` للبناء مع Xdebug. راجع `docker/README.md`.

أوامر مفيدة أثناء التطوير: `qalam:make:plugin` و`qalam:make:theme` و`qalam:hooks:list` و`qalam:doctor` و`qalam:cache:flush`. راجع [مرجع سطر الأوامر](cli.md).
