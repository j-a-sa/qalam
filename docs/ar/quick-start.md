---
title: "البدء السريع"
description: "شغّل موقعاً بقلم، وأضف محتوى تجريبياً، وأنشئ إضافتك الأولى."
lang: ar
dir: rtl
slug: quick-start
order: 10
---

# البدء السريع

## ١. شغّل موقعاً

اختر طريقة واحدة:

- **استضافة cPanel:** ارفع ملف ZIP الخاص بقلم، وأنشئ قاعدة بيانات MySQL، ثم افتح `/install`. التفاصيل في [تثبيت قلم](install.md).
- **Docker:** من مجلد قلم أنشئ `docker/.env` وفيه `QALAM_DB_PASSWORD=…`، ثم شغّل `docker compose -f docker/compose.yaml --env-file docker/.env up -d`، وافتح http://localhost:8080/install.
- **جهازك:** شغّل `composer install`، ثم قدّم المجلد عبر Laravel Herd أو `php artisan serve`، وافتح الموقع.

يفحص المثبّت الخادم، ويتصل بقاعدة البيانات، وينشئ حساب المدير. لا يوجد مفتاح ترخيص ولا تسجيل.

## ٢. افحصه

```
php artisan qalam:doctor
```

يفحص أمر الفحص الخادمَ وقاعدة البيانات ومهمة Cron وقائمة الانتظار والكاش والتحديثات المعلّقة والإضافات، ويشرح كيف تصلح أي مشكلة يجدها. وفي Docker يفحص أيضاً مشغّل المهام المجدولة ووحدة التخزين والوكيل العكسي.

## ٣. أضف محتوى تجريبياً

```
php artisan db:seed --class=DemoContentSeeder
```

يضيف هذا مقالات وصفحات وتصنيفات ووسوماً وصوراً وقوائم بالعربية والإنجليزية.

## ٤. أنشئ إضافة

```
php artisan qalam:make:plugin my-plugin --name="My Plugin"
php artisan qalam:plugin:activate my-plugin
```

افتح `plugins/my-plugin/src/Plugin.php`. الهيكل الجاهز يضيف سطراً أسفل كل مقالة (اضبط نصه من **الإضافات ← My Plugin ← الإعدادات**)، ويسجّل المقالات المنشورة في جدول خاص به، ويضيف صفحة إلى خريطة الموقع، ويجيب على `/my-plugin`. شغّل اختباره:

```
vendor/bin/pest plugins/my-plugin/tests
```

ثم اقرأ [تطوير الإضافات](plugins.md) و[مرجع الخطافات](hooks.md).

## ٥. أنشئ قالباً

```
php artisan qalam:make:theme my-theme --child-of=qalam-default
php artisan qalam:theme:activate my-theme
```

يبدأ القالب الفرعي شبه فارغ ويرث كل شيء من القالب الأب. عدّل `themes/my-theme/assets/style.css` والملفات التي تريدها. راجع [تطوير القوالب](themes.md).

## ٦. راقب خطافاتك

شغّل **النظام ← الصيانة والأدوات ← معلومات النظام ← تتبّع الخطافات**. بعدها تعرض كل صفحة للمديرين الخطافات التي عملت، وعدد المستمعين لكل منها، والوقت الذي استغرقته كل إضافة. أوقفه عند الانتهاء.

كل أمر يجيب أيضاً بالعربية (`--lang=ar`) وبصيغة JSON للسكربتات (`--json`). راجع [مرجع سطر الأوامر](cli.md).
