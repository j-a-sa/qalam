<?php

declare(strict_types=1);

namespace App\Mail;

use App\Core\Settings\Settings;
use App\Filament\Pages\Updates;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class UpdateAvailable extends Mailable
{
    /** @param  array{version: string, changelog?: string|array|null, security?: bool}  $release */
    public function __construct(public array $release) {}

    public function envelope(): Envelope
    {
        $key = ($this->release['security'] ?? false) === true ? 'updates.mail_subject_security' : 'updates.mail_subject';

        return new Envelope(subject: __($key, ['version' => $this->release['version'], 'site' => $this->site()]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.update-available', with: [
            'site' => $this->site(),
            'version' => (string) $this->release['version'],
            'current' => (string) config('qalam.version'),
            'security' => ($this->release['security'] ?? false) === true,
            'auto' => ($this->release['security'] ?? false) === true && app(\App\Updater\AutoSecurityUpdate::class)->enabled() && ! config('qalam.demo.enabled'),
            'changelog' => $this->changelog(),
            'url' => Updates::getUrl(panel: 'admin'),
        ]);
    }

    private function changelog(): string
    {
        $changelog = $this->release['changelog'] ?? '';

        if (is_array($changelog)) {
            $changelog = $changelog[app()->getLocale()] ?? $changelog['en'] ?? (reset($changelog) ?: '');
        }

        return is_string($changelog) ? trim($changelog) : '';
    }

    private function site(): string
    {
        return (string) app(Settings::class)->get('general.site_title', config('app.name', 'Qalam'));
    }
}
