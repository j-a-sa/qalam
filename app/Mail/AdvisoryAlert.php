<?php

declare(strict_types=1);

namespace App\Mail;

use App\Core\Settings\Settings;
use App\Filament\Pages\ManageThemes;
use App\Filament\Pages\Plugins\ManagePlugins;
use App\Plugins\PluginManager;
use App\Themes\ThemeManager;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AdvisoryAlert extends Mailable
{
    /** @param  list<array{type: string, slug: string, severity: string, title: string, details: string, fixed_in: ?string, url: string}>  $advisories */
    public function __construct(public array $advisories) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('market.advisory_mail_subject', ['site' => $this->site()]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.advisory-alert', with: [
            'site' => $this->site(),
            'items' => array_map(fn (array $a) => $a + [
                'name' => $a['type'] === 'plugin'
                    ? (app(PluginManager::class)->manifest($a['slug'])?->name() ?? $a['slug'])
                    : (app(ThemeManager::class)->find($a['slug'])?->name() ?? $a['slug']),
                'admin' => $a['type'] === 'plugin' ? ManagePlugins::getUrl(panel: 'admin') : ManageThemes::getUrl(panel: 'admin'),
            ], $this->advisories),
        ]);
    }

    private function site(): string
    {
        return (string) app(Settings::class)->get('general.site_title', config('app.name', 'Qalam'));
    }
}
