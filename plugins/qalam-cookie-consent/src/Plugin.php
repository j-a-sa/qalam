<?php

namespace QalamCookieConsent;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Plugins\PluginManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Authenticatable;
use QalamCookieConsent\Filament\CookieScanPage;
use QalamCookieConsent\Filament\PrivacyPolicyPage;

class Plugin extends BasePlugin
{
    public const COOKIE = 'qalam_consent';

    /** Every consent category the site knows about, offered in the banner or not. */
    public const CATEGORIES = ['analytics', 'marketing'];

    public function register(): void
    {
        Hooks::filter('head.tags', fn (string $tags) => $tags.$this->bootstrap(), 1);
        Hooks::filter('theme.body_end', fn (string $html) => $html.$this->banner(), 50);
        Hooks::filter('theme.footer', fn (string $html) => $this->setting('settings_link', true)
            ? $html.'<a href="#" data-qalam-consent-open style="font-size:.85rem;opacity:.8">'.e(__('qalam-cookie-consent::messages.settings')).'</a>'
            : $html, 90);
        Hooks::filter('post.content', fn (string $html) => CookieList::expand($html), 20);
        Hooks::filter('admin.hubs', fn (array $hubs) => $hubs + ['privacy' => [
            'label' => __('qalam-cookie-consent::messages.hub'),
            'icon' => 'heroicon-o-finger-print',
            'group' => __('admin.nav.site'),
            'sort' => 60,
            'items' => [
                ['plugin' => 'qalam-cookie-consent', 'label' => __('admin.hubs.settings')],
                ['page' => CookieScanPage::class],
                ['page' => PrivacyPolicyPage::class],
            ],
        ]]);
    }

    public static function instance(): ?self
    {
        $plugin = app(PluginManager::class)->instance('qalam-cookie-consent');

        return $plugin instanceof self ? $plugin : null;
    }

    public function adminPages(): array
    {
        return [CookieScanPage::class, PrivacyPolicyPage::class];
    }

    public function schedule(Schedule $schedule): void
    {
        if ($this->setting('weekly_scan', false)) {
            $schedule->call(fn () => Scanner::run())->weeklyOn(1, '03:20')->name('qalam-cookie-consent:scan')->withoutOverlapping(30);
        }
    }

    /** Administrators report the cookie names their browser sees, and manage the scan. */
    public static function canReport(?Authenticatable $user): bool
    {
        return $user !== null && method_exists($user, 'hasRole') && $user->hasRole('admin');
    }

    public function bootstrap(): string
    {
        $version = max(1, (int) $this->setting('version', 1));
        $offered = json_encode($this->offered());

        // A category the banner does not offer counts as granted once the visitor accepted
        // everything that was offered ("Accept all" also stores all:true and every known category).
        return '<script nonce="'.e(\App\Core\Security\Csp::nonce()).'">(function(){var m=document.cookie.match(/(?:^|; )'.self::COOKIE.'=([^;]*)/),c=null,o='.$offered.';try{c=m?JSON.parse(decodeURIComponent(m[1])):null}catch(e){}if(c&&c.v!=='.$version.')c=null;window.qalamConsent={state:c,offered:o,has:function(k){var s=this.state;if(k==="necessary")return true;if(!s)return false;if(s.all===true||s[k]===true)return true;if(s[k]===undefined&&o.indexOf(k)<0&&o.length){for(var i=0;i<o.length;i++){if(s[o[i]]!==true)return false}return true}return false}};})();</script>'."\n"
            .($this->setting('consent_mode', true) ? str_replace('<script>', '<script nonce="'.e(\App\Core\Security\Csp::nonce()).'">', self::CONSENT_MODE)."\n" : '');
    }

    /**
     * Google Consent Mode v2: every Google signal starts denied, the saved choice updates it before any
     * Google tag loads, and a choice made in the banner updates it at once (the qalam:consent event).
     */
    public const CONSENT_MODE = '<script>(function(){var w=window,q=w.qalamConsent;if(!q)return;w.dataLayer=w.dataLayer||[];function g(){w.dataLayer.push(arguments)}function m(){var a=q.has("analytics")?"granted":"denied",k=q.has("marketing")?"granted":"denied";return{analytics_storage:a,ad_storage:k,ad_user_data:k,ad_personalization:k}}g("consent","default",{analytics_storage:"denied",ad_storage:"denied",ad_user_data:"denied",ad_personalization:"denied",functionality_storage:"granted",security_storage:"granted",wait_for_update:500});if(q.state)g("consent","update",m());document.addEventListener("qalam:consent",function(){g("consent","update",m())});})();</script>';

    /** @return list<string> */
    public function offered(): array
    {
        return array_keys(array_filter([
            'analytics' => (bool) $this->setting('analytics', true),
            'marketing' => (bool) $this->setting('marketing', true),
        ]));
    }

    public function banner(): string
    {
        $locale = app()->getLocale() === 'en' ? 'en' : 'ar';
        $privacy = trim((string) $this->setting('privacy_url'));

        return view('qalam-cookie-consent::banner', [
            'text' => (string) $this->setting('text_'.$locale),
            'privacy' => $privacy !== '' ? self::safeLink($privacy) : \App\Core\Content\PrivacyPage::url(),
            'layout' => $this->setting('layout') === 'box' ? 'box' : 'bar',
            'categories' => $this->offered(),
            'known' => self::CATEGORIES,
            'reject' => (bool) $this->setting('reject_button', true),
            'version' => max(1, (int) $this->setting('version', 1)),
            'days' => max(1, min(395, (int) $this->setting('days', 180))),
            'cookie' => self::COOKIE,
            'dir' => qalam_dir(),
            'lists' => array_map(fn (array $rows) => array_map(fn (array $row) => ['name' => $row['name'], 'provider' => $row['provider'], 'purpose' => Store::text($row['purpose'], $locale)], $rows), Store::byCategory()),
            'report' => self::canReport(auth()->user()) ? ['url' => route('qalam-cookie-consent.seen', [], false), 'token' => csrf_token()] : null,
        ])->render();
    }

    /** A site-relative path or an absolute http(s) URL; anything else (javascript:, //host) is dropped. */
    public static function safeLink(string $url): ?string
    {
        $url = trim($url);

        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\')) {
            return $url;
        }

        return preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }
}
