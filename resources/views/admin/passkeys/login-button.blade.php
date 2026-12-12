@if (\App\Core\Security\Passkeys::enabled())
<div x-data="{ busy: false, error: '' }" x-show="window.PublicKeyCredential" style="display:grid;gap:.5rem;margin-top:1rem">
    @include('admin.passkeys.script')
    <x-filament::button type="button" color="gray" outlined icon="heroicon-o-finger-print" x-bind:disabled="busy" x-on:click="
        busy = true; error = '';
        window.QalamPasskeys.assert(@js(route('qalam.passkeys.login.options')))
            .then((response) => window.QalamPasskeys.post(@js(route('qalam.passkeys.login')), { response }))
            .then((result) => { window.location.href = result.redirect; })
            .catch((e) => { error = window.QalamPasskeys.cancelled(e) ? '' : e.message; busy = false; });
    ">{{ __('security.passkeys.sign_in') }}</x-filament::button>
    <p x-show="error" x-text="error" style="margin:0;color:rgb(220 38 38);font-size:.875rem;text-align:center"></p>
</div>
@endif
