<div x-data="{ busy: false, error: '' }" class="qalam-passkey-challenge" style="display:grid;gap:.6rem">
    @include('admin.passkeys.script')
    <p style="margin:0;font-size:.875rem;opacity:.8">{{ __('security.passkeys.challenge_help') }}</p>
    <x-filament::button type="button" icon="heroicon-o-finger-print" x-bind:disabled="busy" x-on:click="
        if (!window.QalamPasskeys.supported) { error = @js(__('security.passkeys.unsupported')); return; }
        busy = true; error = '';
        const form = $el.closest('form');
        window.QalamPasskeys.assert(@js(route('qalam.passkeys.login.options'))).then((response) => {
            const input = form.querySelector('[data-qalam-passkey-input]');
            input.value = JSON.stringify(response);
            input.dispatchEvent(new Event('input', { bubbles: true }));
            form.requestSubmit();
        }).catch((e) => { error = window.QalamPasskeys.cancelled(e) ? '' : e.message; }).finally(() => { busy = false; });
    ">{{ __('security.passkeys.use') }}</x-filament::button>
    <p x-show="error" x-text="error" style="margin:0;color:rgb(220 38 38);font-size:.875rem"></p>
</div>
