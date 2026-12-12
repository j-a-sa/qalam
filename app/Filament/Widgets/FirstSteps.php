<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Core\Settings\Settings;
use App\Filament\Pages\SiteSettings;
use App\Filament\Resources\Pages\PageResource;
use App\Models\Post;
use Filament\Widgets\Widget;
use Throwable;

/** The first things to do on a new site, until they are done or an admin hides the list. */
class FirstSteps extends Widget
{
    public const DISMISSED_KEY = 'onboarding.dismissed';

    public const TEST_MAIL_KEY = 'onboarding.test_mail_sent';

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'admin.widgets.first-steps';

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        return (auth()->user()?->can('settings.manage') ?? false)
            && ! config('qalam.demo.enabled')
            && ! app(Settings::class)->get(self::DISMISSED_KEY, false)
            && ! self::allDone();
    }

    /** @return list<array{key: string, label: string, done: bool, url: ?string}> */
    public static function steps(): array
    {
        $settings = app(Settings::class);
        $siteSettings = SiteSettings::canAccess() ? SiteSettings::getUrl() : null;
        $backups = \App\Filament\Pages\BackupPage::canAccess() ? \App\Filament\Pages\BackupPage::getUrl() : null;

        return [
            ['key' => 'identity', 'done' => filled($settings->get('general.tagline')), 'url' => $siteSettings],
            ['key' => 'logo', 'done' => filled($settings->get('general.logo')), 'url' => $siteSettings],
            ['key' => 'mail', 'done' => (bool) $settings->get(self::TEST_MAIL_KEY, false) || (($settings->get('mail.mailer') === 'smtp') && filled($settings->get('mail.host'))), 'url' => $siteSettings],
            ['key' => 'seo', 'done' => filled($settings->get('seo.meta_description')), 'url' => $siteSettings],
            ['key' => 'page', 'done' => Post::query()->where('type', Post::TYPE_PAGE)->published()->exists(), 'url' => PageResource::canCreate() ? PageResource::getUrl('create') : null],
            ['key' => 'backup', 'done' => self::hasBackup(), 'url' => $backups],
        ];
    }

    public static function allDone(): bool
    {
        return collect(self::steps())->every('done');
    }

    /** @return list<array{key: string, label: string, done: bool, url: ?string}> */
    public function items(): array
    {
        return array_map(fn (array $step) => $step + ['label' => __('dashboard.first_steps.'.$step['key'])], self::steps());
    }

    public function dismiss(): void
    {
        abort_unless(auth()->user()?->can('settings.manage'), 403);

        app(Settings::class)->set(self::DISMISSED_KEY, true);
        $this->redirect(\App\Filament\Pages\Dashboard::getUrl(), navigate: false);
    }

    private static function hasBackup(): bool
    {
        try {
            return \App\Core\Backup\Backups::all() !== [];
        } catch (Throwable) {
            return false;
        }
    }
}
