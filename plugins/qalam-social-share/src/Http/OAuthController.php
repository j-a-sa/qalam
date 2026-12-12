<?php

namespace QalamSocialShare\Http;

use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use QalamSocialShare\Auto\XOAuth;
use QalamSocialShare\Filament\AutoPostPage;

class OAuthController
{
    public function x(Request $request): RedirectResponse
    {
        abort_unless(AutoPostPage::canAccess() && ! config('qalam.demo.enabled'), 403);

        $error = XOAuth::complete($request, (int) auth()->id());

        if ($error === null) {
            Notification::make()->title(__('qalam-social-share::auto.connected', ['network' => 'X']))->body(__('qalam-social-share::auto.connected_next'))->success()->send();
        } else {
            Notification::make()->title(__('qalam-social-share::auto.connect_failed'))->body(__('qalam-social-share::auto.'.$error))->danger()->persistent()->send();
        }

        return redirect()->to(AutoPostPage::getUrl());
    }
}
