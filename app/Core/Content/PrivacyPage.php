<?php

declare(strict_types=1);

namespace App\Core\Content;

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Themes\ViewData;

/**
 * The page chosen as the privacy policy (Settings, Privacy). Its address, in the visitor's language when
 * the page has a published version in it, is linked from every theme's footer, the page head, the sign-up
 * page and the forms that collect personal data.
 */
final class PrivacyPage
{
    public const KEY = 'privacy.page_id';

    public static function id(): ?int
    {
        $id = (int) rescue(fn () => app(Settings::class)->get(self::KEY), 0, false);

        return $id > 0 ? $id : null;
    }

    public static function page(?string $locale = null): ?Post
    {
        $id = self::id();

        if ($id === null) {
            return null;
        }

        $page = Post::query()->ofType(Post::TYPE_PAGE)->published()->find($id);

        return $page === null ? null : (Translations::of($page)->get($locale ?? app()->getLocale()) ?? $page);
    }

    public static function url(?string $locale = null): ?string
    {
        $page = self::page($locale);

        return $page ? ViewData::postUrl($page) : null;
    }

    /** The footer link every theme shows through its footer hook. */
    public static function footerLink(): string
    {
        $url = self::url();

        return $url === null ? '' : '<a href="'.e($url).'" class="q-privacy-link" rel="privacy-policy" style="font-size:.85rem;opacity:.8">'.e(__('settings.privacy.link')).'</a>';
    }
}
