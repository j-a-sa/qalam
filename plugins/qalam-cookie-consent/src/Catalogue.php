<?php

namespace QalamCookieConsent;

final class Catalogue
{
    private const SESSION = ['ar' => 'حتى إغلاق المتصفح', 'en' => 'Until the browser closes'];

    /**
     * Known cookies. A name ending in * matches every cookie that starts with the rest of it.
     *
     * @return list<array{name: string, provider: string, category: string, tracker: ?string, purpose: array{ar: string, en: string}, duration: array{ar: string, en: string}}>
     */
    public static function cookies(): array
    {
        $days = max(1, min(395, (int) (Plugin::instance()?->setting('days', 180) ?? 180)));
        $session = (string) config('session.cookie');
        $lifetime = max(1, (int) config('session.lifetime', 120));
        $qalam = 'Qalam';

        $list = [
            [Plugin::COOKIE, $qalam, 'necessary', null, 'يحفظ اختيارك في شريط ملفات تعريف الارتباط.', 'Remembers your cookie choice.', $days.' يوماً', $days.' days'],
            [$session, $qalam, 'necessary', null, 'يربط زياراتك بجلسة آمنة على الموقع (تسجيل الدخول والنماذج).', 'Keeps your secure session on the site (sign-in and forms).', $lifetime.' دقيقة', $lifetime.' minutes'],
            ['XSRF-TOKEN', $qalam, 'necessary', null, 'يحمي النماذج من الطلبات المزورة.', 'Protects forms against forged requests.', $lifetime.' دقيقة', $lifetime.' minutes'],
            ['remember_*', $qalam, 'necessary', null, 'يبقيك مسجلاً للدخول إذا اخترت «تذكرني».', 'Keeps you signed in when you choose "Remember me".', '400 يوم', '400 days'],
            ['qalam_theme_preview', $qalam, 'necessary', null, 'يعرض قالباً للمعاينة لمدير الموقع فقط.', 'Shows a theme preview to the site administrator only.', self::SESSION['ar'], self::SESSION['en']],
            ['qalam_maintenance_session', $qalam, 'necessary', null, 'يسمح بتصفح الموقع أثناء وضع الصيانة لمن معه رابط التجاوز.', 'Lets people with the bypass link browse during maintenance.', '7 أيام', '7 days'],
            ['_ga', 'Google Analytics', 'analytics', 'google-analytics', 'يميز الزوار لحساب إحصاءات الزيارات.', 'Distinguishes visitors to count visits.', 'سنتان', '2 years'],
            ['_ga_*', 'Google Analytics', 'analytics', 'google-analytics', 'يحفظ حالة الجلسة في Google Analytics 4.', 'Keeps the session state in Google Analytics 4.', 'سنتان', '2 years'],
            ['_gid', 'Google Analytics', 'analytics', 'google-analytics', 'يميز الزوار خلال يوم واحد.', 'Distinguishes visitors for one day.', '24 ساعة', '24 hours'],
            ['_gat*', 'Google Analytics', 'analytics', 'google-analytics', 'يحد من عدد الطلبات المرسلة إلى Google Analytics.', 'Limits the request rate to Google Analytics.', 'دقيقة واحدة', '1 minute'],
            ['_gcl_au', 'Google Ads', 'marketing', 'google-ads', 'يقيس تحويلات الإعلانات.', 'Measures ad conversions.', '3 أشهر', '3 months'],
            ['IDE', 'Google Ads (DoubleClick)', 'marketing', 'google-ads', 'يعرض إعلانات مخصصة ويقيس أداءها.', 'Shows personalised ads and measures them.', 'سنة واحدة', '1 year'],
            ['test_cookie', 'Google Ads (DoubleClick)', 'marketing', 'google-ads', 'يتحقق من قبول المتصفح لملفات تعريف الارتباط.', 'Checks whether the browser accepts cookies.', '15 دقيقة', '15 minutes'],
            ['__gads', 'Google AdSense', 'marketing', 'adsense', 'يعرض الإعلانات ويقيس أداءها.', 'Serves ads and measures their performance.', '13 شهراً', '13 months'],
            ['__gpi', 'Google AdSense', 'marketing', 'adsense', 'يحفظ تفضيلات الإعلانات.', 'Stores ad preferences.', '13 شهراً', '13 months'],
            ['__eoi', 'Google AdSense', 'marketing', 'adsense', 'يحمي من الاحتيال في الإعلانات.', 'Helps prevent ad fraud.', '6 أشهر', '6 months'],
            ['_fbp', 'Meta (Facebook)', 'marketing', 'meta', 'يتتبع الزيارات لإعلانات فيسبوك وإنستغرام.', 'Tracks visits for Facebook and Instagram ads.', '3 أشهر', '3 months'],
            ['_fbc', 'Meta (Facebook)', 'marketing', 'meta', 'يحفظ آخر نقرة على إعلان من فيسبوك.', 'Stores the last Facebook ad click.', '3 أشهر', '3 months'],
            ['fr', 'Meta (Facebook)', 'marketing', 'meta', 'يعرض إعلانات فيسبوك ويقيسها.', 'Delivers and measures Facebook ads.', '3 أشهر', '3 months'],
            ['_ttp', 'TikTok', 'marketing', 'tiktok', 'يقيس أداء إعلانات تيك توك.', 'Measures TikTok ad performance.', '13 شهراً', '13 months'],
            ['_tt_enable_cookie', 'TikTok', 'marketing', 'tiktok', 'يتحقق من دعم ملفات تعريف الارتباط لبكسل تيك توك.', 'Checks cookie support for the TikTok pixel.', '13 شهراً', '13 months'],
            ['_scid', 'Snapchat', 'marketing', 'snap', 'يميز الزوار لإعلانات سناب شات.', 'Identifies visitors for Snapchat ads.', '13 شهراً', '13 months'],
            ['_scid_r', 'Snapchat', 'marketing', 'snap', 'يقيس إعادة الاستهداف في سناب شات.', 'Measures Snapchat retargeting.', '13 شهراً', '13 months'],
            ['_sctr', 'Snapchat', 'marketing', 'snap', 'يحفظ وقت آخر زيارة لإعلانات سناب شات.', 'Stores the last visit time for Snapchat ads.', 'سنة واحدة', '1 year'],
            ['muc_ads', 'X (Twitter)', 'marketing', 'x', 'يقيس أداء إعلانات X.', 'Measures X ad performance.', 'سنتان', '2 years'],
            ['li_fat_id', 'LinkedIn', 'marketing', 'linkedin', 'يقيس تحويلات إعلانات لينكدإن.', 'Measures LinkedIn ad conversions.', 'شهر واحد', '1 month'],
            ['_pin_unauth', 'Pinterest', 'marketing', 'pinterest', 'يقيس أداء إعلانات بنترست.', 'Measures Pinterest ad performance.', 'سنة واحدة', '1 year'],
            ['_clck', 'Microsoft Clarity', 'analytics', 'clarity', 'يحفظ معرف الزائر في Clarity.', 'Stores the Clarity visitor ID.', 'سنة واحدة', '1 year'],
            ['_clsk', 'Microsoft Clarity', 'analytics', 'clarity', 'يربط مشاهدات الصفحات في جلسة واحدة.', 'Joins page views into one session.', 'يوم واحد', '1 day'],
            ['CLID', 'Microsoft Clarity', 'analytics', 'clarity', 'يميز أول زيارة للموقع في Clarity.', 'Marks the first Clarity visit.', 'سنة واحدة', '1 year'],
            ['MUID', 'Microsoft', 'marketing', 'clarity', 'يميز متصفحات زوار خدمات مايكروسوفت.', 'Identifies browsers across Microsoft services.', '13 شهراً', '13 months'],
            ['_hj*', 'Hotjar', 'analytics', 'hotjar', 'يسجل طريقة استخدام الصفحات لتحليلها.', 'Records how pages are used for analysis.', 'حتى سنة', 'Up to 1 year'],
            ['_ym_*', 'Yandex Metrica', 'analytics', 'yandex', 'يميز الزوار لحساب الإحصاءات.', 'Distinguishes visitors for statistics.', 'سنة واحدة', '1 year'],
            ['YSC', 'YouTube', 'marketing', 'youtube', 'يحفظ مشاهدات الفيديو المضمن.', 'Tracks views of embedded videos.', self::SESSION['ar'], self::SESSION['en']],
            ['VISITOR_INFO1_LIVE', 'YouTube', 'marketing', 'youtube', 'يقدّر سرعة الاتصال ويخصص التوصيات.', 'Estimates bandwidth and personalises suggestions.', '6 أشهر', '6 months'],
            ['VISITOR_PRIVACY_METADATA', 'YouTube', 'marketing', 'youtube', 'يحفظ حالة موافقة الزائر في يوتيوب.', 'Stores the visitor\'s YouTube consent state.', '6 أشهر', '6 months'],
            ['vuid', 'Vimeo', 'analytics', 'vimeo', 'يحسب مشاهدات فيديو Vimeo المضمن.', 'Counts views of embedded Vimeo videos.', 'سنتان', '2 years'],
            ['__cf_bm', 'Cloudflare', 'necessary', 'cloudflare', 'يميز الزوار من البرامج الآلية لحماية الموقع.', 'Tells people from bots to protect the site.', '30 دقيقة', '30 minutes'],
            ['cf_clearance', 'Cloudflare', 'necessary', 'cloudflare', 'يثبت اجتياز تحقق الحماية.', 'Proves a security check was passed.', 'سنة واحدة', '1 year'],
            ['_cfuvid', 'Cloudflare', 'necessary', 'cloudflare', 'يطبق حدود الطلبات بعدل بين الزوار.', 'Applies rate limits fairly between visitors.', self::SESSION['ar'], self::SESSION['en']],
            ['__stripe_mid', 'Stripe', 'necessary', 'stripe', 'يمنع الاحتيال في المدفوعات.', 'Prevents payment fraud.', 'سنة واحدة', '1 year'],
            ['__stripe_sid', 'Stripe', 'necessary', 'stripe', 'يمنع الاحتيال في المدفوعات خلال الجلسة.', 'Prevents payment fraud during the session.', '30 دقيقة', '30 minutes'],
            ['_GRECAPTCHA', 'Google reCAPTCHA', 'necessary', 'recaptcha', 'يحمي النماذج من البرامج الآلية.', 'Protects forms from bots.', '6 أشهر', '6 months'],
        ];

        return array_map(fn (array $row) => [
            'name' => $row[0],
            'provider' => $row[1],
            'category' => $row[2],
            'tracker' => $row[3],
            'purpose' => ['ar' => $row[4], 'en' => $row[5]],
            'duration' => ['ar' => $row[6], 'en' => $row[7]],
        ], $list);
    }

    /**
     * Script and frame sources. Each pattern is a host (subdomains match too) with an optional path or
     * query prefix; the first tracker with a matching pattern wins, so specific patterns come first.
     *
     * @return array<string, array{provider: string, category: string, patterns: list<string>}>
     */
    public static function trackers(): array
    {
        return [
            'google-ads' => ['provider' => 'Google Ads', 'category' => 'marketing', 'patterns' => ['googletagmanager.com/gtag/js?id=AW-', 'googleadservices.com', 'googleads.g.doubleclick.net', 'doubleclick.net']],
            'google-analytics' => ['provider' => 'Google Analytics', 'category' => 'analytics', 'patterns' => ['googletagmanager.com/gtag/js', 'google-analytics.com']],
            'google-tag-manager' => ['provider' => 'Google Tag Manager', 'category' => 'analytics', 'patterns' => ['googletagmanager.com']],
            'adsense' => ['provider' => 'Google AdSense', 'category' => 'marketing', 'patterns' => ['pagead2.googlesyndication.com', 'googlesyndication.com']],
            'meta' => ['provider' => 'Meta Pixel', 'category' => 'marketing', 'patterns' => ['connect.facebook.net', 'facebook.com/tr']],
            'tiktok' => ['provider' => 'TikTok Pixel', 'category' => 'marketing', 'patterns' => ['analytics.tiktok.com']],
            'snap' => ['provider' => 'Snap Pixel', 'category' => 'marketing', 'patterns' => ['sc-static.net', 'tr.snapchat.com']],
            'x' => ['provider' => 'X (Twitter) Pixel', 'category' => 'marketing', 'patterns' => ['static.ads-twitter.com', 'analytics.twitter.com']],
            'linkedin' => ['provider' => 'LinkedIn Insight', 'category' => 'marketing', 'patterns' => ['snap.licdn.com', 'px.ads.linkedin.com']],
            'pinterest' => ['provider' => 'Pinterest Tag', 'category' => 'marketing', 'patterns' => ['s.pinimg.com/ct', 'ct.pinterest.com']],
            'clarity' => ['provider' => 'Microsoft Clarity', 'category' => 'analytics', 'patterns' => ['clarity.ms']],
            'hotjar' => ['provider' => 'Hotjar', 'category' => 'analytics', 'patterns' => ['static.hotjar.com', 'script.hotjar.com']],
            'yandex' => ['provider' => 'Yandex Metrica', 'category' => 'analytics', 'patterns' => ['mc.yandex.ru', 'mc.yandex.com']],
            'youtube' => ['provider' => 'YouTube', 'category' => 'marketing', 'patterns' => ['youtube.com/embed', 'youtube.com/iframe_api', 'youtube.com/s/player']],
            'vimeo' => ['provider' => 'Vimeo', 'category' => 'analytics', 'patterns' => ['player.vimeo.com']],
            'cloudflare' => ['provider' => 'Cloudflare', 'category' => 'necessary', 'patterns' => ['challenges.cloudflare.com', 'static.cloudflareinsights.com']],
            'stripe' => ['provider' => 'Stripe', 'category' => 'necessary', 'patterns' => ['js.stripe.com']],
            'moyasar' => ['provider' => 'Moyasar', 'category' => 'necessary', 'patterns' => ['cdn.moyasar.com']],
            'tap' => ['provider' => 'Tap Payments', 'category' => 'necessary', 'patterns' => ['tap.company', 'gosell.io']],
            'recaptcha' => ['provider' => 'Google reCAPTCHA', 'category' => 'necessary', 'patterns' => ['google.com/recaptcha', 'gstatic.com/recaptcha', 'recaptcha.net']],
            'hcaptcha' => ['provider' => 'hCaptcha', 'category' => 'necessary', 'patterns' => ['hcaptcha.com']],
        ];
    }

    /** @return array{name: string, provider: string, category: string, tracker: ?string, purpose: array, duration: array}|null */
    public static function cookie(string $name): ?array
    {
        foreach (self::cookies() as $entry) {
            $pattern = $entry['name'];

            if ($pattern === '') {
                continue;
            }

            if (str_ends_with($pattern, '*') ? str_starts_with($name, substr($pattern, 0, -1)) : $name === $pattern) {
                return $entry;
            }
        }

        return null;
    }

    /** @return list<array> The known cookies a tracker sets. */
    public static function cookiesOf(string $tracker): array
    {
        return array_values(array_filter(self::cookies(), fn (array $entry) => $entry['tracker'] === $tracker));
    }

    /** @return array{key: string, provider: string, category: string}|null */
    public static function tracker(string $url): ?array
    {
        $parts = parse_url(str_starts_with($url, '//') ? 'https:'.$url : $url);
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($host === '') {
            return null;
        }

        $host = preg_replace('~^www\.~', '', $host);
        $rest = ($parts['path'] ?? '').(isset($parts['query']) ? '?'.$parts['query'] : '');

        foreach (self::trackers() as $key => $tracker) {
            foreach ($tracker['patterns'] as $pattern) {
                $slash = strcspn($pattern, '/?');
                $domain = substr($pattern, 0, $slash);
                $prefix = substr($pattern, $slash);

                if (($host === $domain || str_ends_with($host, '.'.$domain)) && ($prefix === '' || str_starts_with($rest, $prefix))) {
                    return ['key' => $key, 'provider' => $tracker['provider'], 'category' => $tracker['category']];
                }
            }
        }

        return null;
    }
}
