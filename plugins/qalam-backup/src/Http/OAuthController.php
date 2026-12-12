<?php

namespace QalamBackup\Http;

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use QalamBackup\Config;
use QalamBackup\Filament\CloudPage;
use QalamBackup\OAuth;
use Throwable;

/** The provider sends the administrator back here after the consent screen. */
class OAuthController
{
    public function callback(Request $request): RedirectResponse
    {
        if (! auth()->check()) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }

        abort_unless(CloudPage::canAccess(), 403);

        $flow = OAuth::verify($request->query('state'), $request->session()->pull(OAuth::SESSION), auth()->id());
        $t = fn (string $key, array $r = []) => __('qalam-backup::messages.'.$key, $r);

        if ($flow === null) {
            return $this->back($t('oauth_failed'), $t('oauth_state_invalid'));
        }

        $label = OAuth::providers()[$flow['provider']]::label();
        $code = $request->query('code');

        if ($request->query('error') !== null || ! is_string($code) || $code === '') {
            return $this->back($t('oauth_failed'), $t('oauth_cancelled', ['provider' => $label]));
        }

        try {
            OAuth::finish($flow, Config::get(), $code);
        } catch (Throwable $e) {
            return $this->back($t('oauth_failed'), $e->getMessage());
        }

        Notification::make()->title($t('oauth_connected', ['provider' => $label]))->success()->send();

        return redirect()->to(CloudPage::getUrl(panel: 'admin'));
    }

    private function back(string $title, string $body): RedirectResponse
    {
        Notification::make()->title($title)->body($body)->danger()->persistent()->send();

        return redirect()->to(CloudPage::getUrl(panel: 'admin'));
    }
}
