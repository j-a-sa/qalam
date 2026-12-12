<x-filament-panels::page>
    <form wire:submit="save" style="display:flex;flex-direction:column;gap:1.5rem">
        {{ $this->form }}
        @php($connection = $this->connection())
        @php($linked = $connection['connected'] && ($data['remote'] ?? '') === $connection['remote'])
        <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap">
            @if ($linked)
                <x-filament::badge color="success">{{ __('qalam-backup::messages.oauth_status_connected', ['provider' => $connection['provider']]) }}</x-filament::badge>
                @if ($connection['since'])<span style="font-size:.85rem;opacity:.75">{{ __('qalam-backup::messages.oauth_since', ['date' => $connection['since']]) }}</span>@endif
                @if ($connection['in_use'])
                    <x-filament::badge color="info">{{ __('qalam-backup::messages.in_use') }}</x-filament::badge>
                @endif
            @else
                <x-filament::badge color="gray">{{ __('qalam-backup::messages.oauth_status_disconnected') }}</x-filament::badge>
            @endif
        </div>
        <div style="display:flex;gap:.75rem;flex-wrap:wrap">
            <x-filament::button type="submit">{{ __('qalam-backup::messages.save') }}</x-filament::button>
            <x-filament::button type="button" color="primary" icon="heroicon-o-link" wire:click="connectRemote">{{ $linked ? __('qalam-backup::messages.oauth_reconnect') : __('qalam-backup::messages.oauth_connect') }}</x-filament::button>
            @if ($linked)
                @unless ($connection['in_use'])
                    <x-filament::button type="button" color="success" icon="heroicon-o-archive-box" wire:click="useForBackups">{{ __('qalam-backup::messages.use_for_backups') }}</x-filament::button>
                @endunless
                <x-filament::button type="button" color="gray" wire:click="testRemote">{{ __('qalam-backup::messages.test_remote') }}</x-filament::button>
                <x-filament::button type="button" color="danger" icon="heroicon-o-link-slash" wire:click="disconnectRemote" wire:confirm="{{ __('qalam-backup::messages.oauth_disconnect_confirm') }}">{{ __('qalam-backup::messages.oauth_disconnect') }}</x-filament::button>
            @endif
        </div>
        @if ($connection['backups_url'])
            <p style="font-size:.85rem;opacity:.75">{{ __('qalam-backup::messages.backups_page_hint') }} <a href="{{ $connection['backups_url'] }}" style="text-decoration:underline">{{ __('qalam-backup::messages.backups_page') }}</a></p>
        @endif
    </form>

    <x-filament-actions::modals />
</x-filament-panels::page>
