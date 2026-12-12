# Security policy

## Supported versions

Only the latest release gets security fixes. Sites update from Settings > Updates, and security releases install by themselves unless the site turned that off.

| Version | Security fixes |
|---|---|
| Latest 1.0 release candidate | Yes |
| Older release candidates | No: update to the latest one |

Once 1.0.0 is out, the latest 1.x release is supported. Plugins and themes from Qalam Market follow the same rule: only their latest version is fixed.

## Reporting a vulnerability

Qalam's source is public at https://github.com/j-a-sa/qalam. Please do not open a public issue or pull request for a security problem.

- Use **Report a vulnerability** on the repository's Security tab (a private report), or
- email **qalam@j-a.sa** with the subject "Security".

Include the Qalam version, the plugin or theme and its version if one is involved, the steps to reproduce, and what an attacker gains. Test only on a site you own. Do not access other people's data, run denial-of-service tests, or test the demo, qalamcms.com, jumaah.net or anyone else's site.

## What happens next

- We reply within 3 working days.
- We confirm the problem and agree a disclosure date with you, normally within 30 days of a fix being ready.
- The fix ships as a security release, which updates sites automatically, and the release notes credit you unless you prefer otherwise.

## Scope

In scope: Qalam's core, the plugins and themes bundled with it, and Qalam Market items published by Jumaat Alamal. Items by other authors: report them to their author, and to us if the author does not answer.

Qalam is free software under the GNU GPL, version 2 or later. Copies that others change and distribute are their responsibility; report problems in them to whoever distributes them.

The security features a site owner can turn on are described in [docs/en/security.md](docs/en/security.md).

---

# سياسة الأمان

## الإصدارات المدعومة

إصلاحات الأمان تصل إلى أحدث إصدار فقط. تُحدَّث المواقع من الإعدادات > التحديثات، وتُثبَّت إصدارات الأمان تلقائياً ما لم يوقف الموقع ذلك.

| الإصدار | إصلاحات الأمان |
|---|---|
| أحدث إصدار مرشّح من 1.0 | نعم |
| الإصدارات المرشّحة الأقدم | لا: حدّث إلى أحدثها |

بعد صدور 1.0.0 يُدعَم أحدث إصدار من 1.x. وتتبع إضافات متجر قلم وقوالبه القاعدة نفسها: يُصلَح أحدث إصدار منها فقط.

## الإبلاغ عن ثغرة

كود قلم منشور على https://github.com/j-a-sa/qalam. لا تفتح بلاغاً عاماً أو طلب دمج لمشكلة أمنية.

- استخدم **Report a vulnerability** في تبويب Security في المستودع (بلاغ خاص)، أو
- راسل **qalam@j-a.sa** بعنوان "Security".

اذكر إصدار قلم، والإضافة أو القالب وإصداره إن كان له علاقة، وخطوات إعادة المشكلة، وما يكسبه المهاجم. اختبر على موقع تملكه فقط. لا تصل إلى بيانات الآخرين، ولا تجرِ اختبارات حجب الخدمة، ولا تختبر على الموقع التجريبي أو qalamcms.com أو jumaah.net أو مواقع غيرك.

## ما يحدث بعد ذلك

- نرد خلال 3 أيام عمل.
- نؤكد المشكلة ونتفق معك على موعد الإفصاح، عادةً خلال 30 يوماً من جاهزية الإصلاح.
- يصدر الإصلاح في إصدار أمان يحدّث المواقع تلقائياً، وتذكرك ملاحظات الإصدار ما لم تفضّل غير ذلك.

## النطاق

داخل النطاق: نواة قلم، والإضافات والقوالب المرفقة بها، وعناصر متجر قلم التي تنشرها جمعة الأعمال. عناصر المطوّرين الآخرين: أبلغ مطوّرها، وأبلغنا إن لم يرد.

قلم برنامج حر بموجب رخصة جنو العمومية (GPL) الإصدار الثاني أو أي إصدار لاحق. النسخ التي يعدّلها غيرنا ويوزّعها مسؤوليته، فأبلغ عن مشكلاتها من يوزّعها.

ميزات الأمان التي يستطيع مالك الموقع تفعيلها موصوفة في [docs/ar/security.md](docs/ar/security.md).
