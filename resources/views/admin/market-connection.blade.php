<x-filament-panels::page>
    <x-filament::section>
        <p style="margin:0">{{ __('market.connect.lead') }}</p>
        <ul style="margin:.75rem 0 0;padding-inline-start:1.2rem;opacity:.8;font-size:.9rem">
            <li>{{ __('market.connect.optional') }}</li>
            <li>{{ __('market.connect.purpose') }}</li>
            <li>{{ __('market.connect.privacy') }}</li>
        </ul>
    </x-filament::section>

    <x-filament::section>
        @if ($connection)
            <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:center">
                <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
                    <x-filament::badge color="success" icon="heroicon-o-check-badge">{{ __('market.connect.status_connected') }}</x-filament::badge>
                    @if ($connection['account'] !== '')
                        <span>{{ __('market.connect.account') }}: <bdi><strong>{{ $connection['account'] }}</strong></bdi></span>
                    @endif
                    @if ($connection['connected_at'])
                        <span style="opacity:.7;font-size:.9rem">{{ __('market.connect.since') }}: {{ qalam_admin_date($connection['connected_at'], false) }}</span>
                    @endif
                </div>
                <x-filament::button color="gray" size="sm" wire:click="disconnect" wire:confirm="{{ __('market.connect.disconnect_confirm') }}">{{ __('market.connect.disconnect') }}</x-filament::button>
            </div>
        @elseif ($pending)
            <p style="margin:0 0 1rem">{{ __('market.connect.pending_lead') }}</p>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
                <x-filament::button tag="a" :href="$pending['approve_url']" target="_blank" rel="noopener" icon="heroicon-o-arrow-top-right-on-square">{{ __('market.connect.approve') }}</x-filament::button>
                <x-filament::button color="gray" wire:click="check">{{ __('market.connect.check') }}</x-filament::button>
                <x-filament::button color="gray" outlined wire:click="cancel">{{ __('market.connect.cancel') }}</x-filament::button>
            </div>
        @else
            <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:center">
                <x-filament::badge color="gray">{{ __('market.connect.status_none') }}</x-filament::badge>
                <x-filament::button wire:click="connect" icon="heroicon-o-link">{{ __('market.connect.button') }}</x-filament::button>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
