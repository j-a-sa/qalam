<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">{{ __('qalam-smtp::messages.current') }}</x-slot>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem">
            <div><div style="opacity:.6;font-size:.85rem">{{ __('qalam-smtp::messages.mailer') }}</div><strong dir="ltr">{{ $mailer ?: '—' }}</strong></div>
            <div><div style="opacity:.6;font-size:.85rem">{{ __('qalam-smtp::messages.server') }}</div><strong dir="ltr">{{ $host ? $host.':'.$port.' ('.$encryption.')' : '—' }}</strong></div>
            <div><div style="opacity:.6;font-size:.85rem">{{ __('qalam-smtp::messages.username') }}</div><strong dir="ltr">{{ $username ?: '—' }}</strong></div>
            @if ($oauthActive)
                <div><div style="opacity:.6;font-size:.85rem">{{ __('qalam-smtp::messages.oauth_sign_in') }}</div><strong>{{ __('qalam-smtp::messages.oauth_via', ['provider' => $oauthProvider]) }}</strong></div>
            @else
                <div><div style="opacity:.6;font-size:.85rem">{{ __('qalam-smtp::messages.password') }}</div><strong>{{ $hasPassword ? __('qalam-smtp::messages.saved') : __('qalam-smtp::messages.missing') }}</strong></div>
            @endif
            <div><div style="opacity:.6;font-size:.85rem">{{ __('qalam-smtp::messages.from') }}</div><strong dir="ltr">{{ $from ?: '—' }}</strong></div>
            <div><div style="opacity:.6;font-size:.85rem">{{ __('qalam-smtp::messages.last_day') }}</div><strong>{{ __('qalam-smtp::messages.counts', ['sent' => $sent, 'failed' => $failed]) }}</strong></div>
        </div>
    </x-filament::section>

    @unless ($demo)
        <x-filament::section>
            <x-slot name="heading">{{ __('qalam-smtp::messages.oauth_title') }}</x-slot>
            <div style="display:grid;gap:.75rem">
                <div>
                    @if ($oauthEmail)
                        <strong>{{ $oauthConnected ? __('qalam-smtp::messages.oauth_connected_as', ['provider' => $oauthProvider, 'email' => $oauthEmail]) : __('qalam-smtp::messages.oauth_not_connected') }}</strong>
                        @if ($oauthConnected && ! $oauthActive)
                            <div style="opacity:.75;font-size:.9rem">{{ __('qalam-smtp::messages.oauth_inactive') }}</div>
                        @endif
                    @else
                        <span style="opacity:.75">{{ __('qalam-smtp::messages.oauth_none') }}</span>
                    @endif
                </div>
                @if ($oauthError)
                    <div role="alert" style="color:rgb(220,38,38);font-weight:600">{{ $oauthError }}@if ($oauthErrorAt) <span style="font-weight:400;opacity:.8">({{ $oauthErrorAt->diffForHumans() }})</span>@endif</div>
                @endif
                <div>
                    <div style="opacity:.6;font-size:.85rem">{{ __('qalam-smtp::messages.oauth_redirect_uri') }}</div>
                    <code dir="ltr" style="user-select:all;word-break:break-all">{{ $redirectUri }}</code>
                </div>
            </div>
        </x-filament::section>
    @endunless

    @unless ($logging)
        @include('admin.feature-off', ['label' => __('qalam-smtp::messages.log_title'), 'url' => $logSettingsUrl])
    @endunless

    {{ $this->table }}
</x-filament-panels::page>
