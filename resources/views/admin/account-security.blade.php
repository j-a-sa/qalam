<x-filament-panels::page>
    @php($t = fn (string $key, array $replace = []) => __('security.'.$key, $replace))

    @if (\App\Core\Security\Passkeys::enabled())
        <x-filament::section :heading="$t('passkeys.heading')" :description="$t('passkeys.help')">
            @include('admin.passkeys.script')

            @if ($recoveryCodes !== [])
                <div style="margin-bottom:1rem;padding:1rem;border-radius:.75rem;border:1px solid rgb(234 179 8 / .5);background:rgb(254 249 195 / .4)">
                    <p style="margin:0 0 .5rem;font-weight:600">{{ $t('passkeys.codes_title') }}</p>
                    <p style="margin:0 0 .75rem;font-size:.875rem">{{ $t('passkeys.codes_help') }}</p>
                    <ul dir="ltr" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(9rem,1fr));gap:.4rem;font-family:monospace;margin:0 0 .75rem;padding:0;list-style:none">
                        @foreach ($recoveryCodes as $code)<li>{{ $code }}</li>@endforeach
                    </ul>
                    <x-filament::button size="sm" color="gray" wire:click="hideRecoveryCodes">{{ $t('passkeys.codes_saved') }}</x-filament::button>
                </div>
            @endif

            <div style="display:grid;gap:.5rem">
                @forelse ($this->passkeys() as $passkey)
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:.6rem 0;border-bottom:1px solid rgb(0 0 0 / .06)">
                        <div>
                            <div style="font-weight:600">{{ $passkey->name }}</div>
                            <div style="font-size:.8rem;opacity:.7">{{ $t('passkeys.added_on', ['date' => qalam_date($passkey->created_at)]) }}@if ($passkey->last_used_at) · {{ $t('passkeys.used_on', ['date' => qalam_date($passkey->last_used_at, true)]) }}@endif</div>
                        </div>
                        @if ($this->canManagePasskeys())
                            <x-filament::button size="sm" color="danger" outlined wire:click="removePasskey({{ $passkey->getKey() }})" wire:confirm="{{ $t('passkeys.remove_confirm') }}">{{ $t('passkeys.remove') }}</x-filament::button>
                        @endif
                    </div>
                @empty
                    <p style="margin:0;opacity:.75">{{ $t('passkeys.none') }}</p>
                @endforelse
            </div>

            @if ($this->canManagePasskeys() && ! $this->passwordConfirmed())
                <form wire:submit="confirmPassword" style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-top:1rem">
                    <p style="flex-basis:100%;margin:0;font-size:.875rem;opacity:.8">{{ $t('confirm.help') }}</p>
                    <x-filament::input.wrapper style="flex:1;min-width:12rem" :valid="! $errors->has('confirmPassword')">
                        <x-filament::input type="password" wire:model="confirmPassword" autocomplete="current-password" :placeholder="$t('confirm.label')" />
                    </x-filament::input.wrapper>
                    <x-filament::button type="submit" color="gray">{{ $t('confirm.button') }}</x-filament::button>
                    @error('confirmPassword')<p style="flex-basis:100%;margin:0;color:rgb(220 38 38);font-size:.875rem">{{ $message }}</p>@enderror
                </form>
            @elseif ($this->canManagePasskeys())
                <div x-data="{ name: '', busy: false, error: '' }" style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-top:1rem">
                    <x-filament::input.wrapper style="flex:1;min-width:12rem">
                        <x-filament::input type="text" x-model="name" maxlength="100" :placeholder="$t('passkeys.name_placeholder')" />
                    </x-filament::input.wrapper>
                    <x-filament::button icon="heroicon-o-finger-print" x-bind:disabled="busy" x-on:click="
                        if (!window.QalamPasskeys.supported) { error = @js($t('passkeys.unsupported')); return; }
                        busy = true; error = '';
                        window.QalamPasskeys.create(@js(route('qalam.passkeys.register.options')), @js(route('qalam.passkeys.register')), name)
                            .then((result) => { name = ''; $wire.passkeyAdded(result.recovery_codes || []); })
                            .catch((e) => { error = window.QalamPasskeys.cancelled(e) ? '' : e.message; })
                            .finally(() => { busy = false; });
                    ">{{ $t('passkeys.add') }}</x-filament::button>
                    @if (\App\Core\Security\Passkeys::has($this->user()))
                        <x-filament::button color="gray" wire:click="newRecoveryCodes" wire:confirm="{{ $t('passkeys.codes_confirm') }}">{{ $t('passkeys.codes_new') }}</x-filament::button>
                    @endif
                    <p x-show="error" x-text="error" style="flex-basis:100%;margin:0;color:rgb(220 38 38);font-size:.875rem"></p>
                </div>
            @endif
        </x-filament::section>
    @endif

    <x-filament::section :heading="$t('sessions.heading')" :description="$t('sessions.help')">
        @if (! \App\Core\Security\UserSessions::available())
            <p style="margin:0;opacity:.75">{{ $t('sessions.unavailable') }}</p>
        @else
            <div style="display:grid;gap:.5rem">
                @foreach ($this->sessions() as $session)
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:.6rem 0;border-bottom:1px solid rgb(0 0 0 / .06)">
                        <div>
                            <div style="font-weight:600">{{ $session['browser'] }} @if ($session['current'])<x-filament::badge color="success" style="display:inline-flex">{{ $t('sessions.current') }}</x-filament::badge>@endif</div>
                            <div style="font-size:.8rem;opacity:.7"><span dir="ltr">{{ $session['ip'] ?? '—' }}</span> · {{ $t('sessions.active', ['date' => qalam_date($session['last_active'], true)]) }}</div>
                        </div>
                        @unless ($session['current'])
                            <x-filament::button size="sm" color="gray" wire:click="endSession(@js($session['id']))">{{ $t('sessions.end') }}</x-filament::button>
                        @endunless
                    </div>
                @endforeach
            </div>
        @endif
        @unless ($this->user()->isDemoAccount())
            <div style="margin-top:1rem">
                <x-filament::button color="danger" outlined wire:click="endOtherSessions" wire:confirm="{{ $t('sessions.end_others_confirm') }}">{{ $t('sessions.end_others') }}</x-filament::button>
            </div>
        @endunless
    </x-filament::section>

    <x-filament::section :heading="$t('devices.heading')" :description="$t('devices.help')">
        <div style="display:grid;gap:.5rem">
            @forelse ($this->devices() as $device)
                <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:.6rem 0;border-bottom:1px solid rgb(0 0 0 / .06)">
                    <div>
                        <div style="font-weight:600">{{ \App\Core\Security\UserAgent::describe($device['user_agent']) }}</div>
                        <div style="font-size:.8rem;opacity:.7"><span dir="ltr">{{ $device['ip'] ?? '—' }}</span> · {{ $t('sessions.active', ['date' => qalam_date(\Illuminate\Support\Carbon::parse($device['last_seen_at']), true)]) }}</div>
                    </div>
                    <x-filament::button size="sm" color="gray" wire:click="forgetDevice({{ (int) $device['id'] }})">{{ $t('devices.forget') }}</x-filament::button>
                </div>
            @empty
                <p style="margin:0;opacity:.75">{{ $t('devices.none') }}</p>
            @endforelse
        </div>
    </x-filament::section>
</x-filament-panels::page>
