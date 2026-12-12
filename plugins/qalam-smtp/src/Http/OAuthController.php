<?php

namespace QalamSmtp\Http;

use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use QalamSmtp\Filament\SmtpPage;
use QalamSmtp\OAuth;

class OAuthController
{
    public function callback(Request $request): RedirectResponse
    {
        abort_unless(SmtpPage::canAccess(), 403);

        $error = OAuth::complete($request, (int) auth()->id());

        if ($error === null) {
            Notification::make()->title(__('qalam-smtp::messages.oauth_connected'))->body(__('qalam-smtp::messages.oauth_connected_next'))->success()->send();
        } else {
            Notification::make()->title(__('qalam-smtp::messages.oauth_failed'))->body(__('qalam-smtp::messages.'.$error))->danger()->persistent()->send();
        }

        return redirect()->to(SmtpPage::getUrl());
    }
}
