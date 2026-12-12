<x-filament-panels::page>
    @if ($demo)
        <x-filament::section>
            <span style="opacity:.8">{{ __('qalam-social-share::auto.demo') }}</span>
        </x-filament::section>
    @elseif (! $scheduler)
        <x-filament::section>
            <span role="alert" style="color:rgb(217,119,6);font-weight:600">{{ __('qalam-social-share::auto.scheduler_stale') }}</span>
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">{{ __('qalam-social-share::auto.accounts') }}</x-slot>
        <x-slot name="description">{{ __('qalam-social-share::auto.accounts_help') }}</x-slot>
        <div style="display:grid;gap:.25rem">
            @foreach ($networks as $network)
                @php($account = $network['account'])
                <div style="display:flex;gap:1rem;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:.7rem 0;border-bottom:1px solid rgba(127,127,127,.15)">
                    <div style="display:grid;gap:.2rem;min-width:0">
                        <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
                            <strong>{{ $network['label'] }}</strong>
                            @if (! $account)
                                <x-filament::badge color="gray">{{ __('qalam-social-share::auto.status.none') }}</x-filament::badge>
                            @elseif ($account->usable())
                                <x-filament::badge color="success">{{ __('qalam-social-share::auto.status.connected') }}</x-filament::badge>
                            @else
                                <x-filament::badge color="danger">{{ __('qalam-social-share::auto.status.reconnect') }}</x-filament::badge>
                            @endif
                            @if ($account && ! $account->auto)
                                <x-filament::badge color="gray">{{ __('qalam-social-share::auto.status.manual') }}</x-filament::badge>
                            @endif
                        </div>
                        @if ($account?->name)
                            <div dir="ltr" style="font-size:.85rem;opacity:.75;text-align:start;word-break:break-all">{{ $account->name }}</div>
                        @endif
                        @if ($account?->error)
                            <div role="alert" style="font-size:.85rem;color:rgb(220,38,38);word-break:break-word">{{ $account->error }}@if ($account->error_at) <span style="opacity:.8">({{ $account->error_at->diffForHumans() }})</span>@endif</div>
                        @endif
                    </div>
                    @unless ($demo)
                        <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
                            {{ ($this->connectAction)(['network' => $network['key']]) }}
                            @if ($account)
                                {{ ($this->testAction)(['network' => $network['key']]) }}
                                {{ ($this->disconnectAction)(['network' => $network['key']]) }}
                            @endif
                        </div>
                    @endunless
                </div>
            @endforeach
        </div>
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>
