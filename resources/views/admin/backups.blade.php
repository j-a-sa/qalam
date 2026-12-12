<x-filament-panels::page>
    @php($status = $this->status())
    @if ($status['last_run'])
        <x-filament::section>
            <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap">
                <x-filament::badge :color="$status['status'] === 'ok' ? 'success' : 'danger'">
                    {{ $status['status'] === 'ok' ? __('backups.last_ok') : __('backups.last_failed') }}
                </x-filament::badge>
                <span>{{ $status['last_run'] }}</span>
                @if ($status['message'])<span style="opacity:.75">— {{ $status['message'] }}</span>@endif
            </div>
        </x-filament::section>
    @endif

    <x-filament::section :heading="__('backups.backups')">
        @php($backups = $this->backups())
        @if ($backups === [])
            <p style="opacity:.7">{{ __('backups.none') }}</p>
        @else
            <div style="display:grid;gap:.5rem">
                @foreach ($backups as $backup)
                    <div style="display:flex;gap:1rem;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:.6rem 0;border-bottom:1px solid rgba(127,127,127,.15)">
                        <div>
                            <div style="font-family:monospace;font-size:.85rem" dir="ltr">{{ $backup['name'] }}</div>
                            <div style="font-size:.8rem;opacity:.7">{{ $backup['date'] }} · {{ $backup['human_size'] }}</div>
                        </div>
                        <div style="display:flex;gap:.5rem;align-items:center">
                            {{ ($this->downloadAction)(['name' => $backup['name']]) }}
                            {{ ($this->restoreAction)(['name' => $backup['name']]) }}
                            {{ ($this->deleteAction)(['name' => $backup['name']]) }}
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:1.5rem">
        {{ $this->form }}
        <div style="display:flex;gap:.75rem;flex-wrap:wrap">
            <x-filament::button type="submit">{{ __('backups.save') }}</x-filament::button>
            @if (($data['remote'] ?? 'none') !== 'none')
                <x-filament::button type="button" color="gray" wire:click="testRemote">{{ __('backups.test_remote') }}</x-filament::button>
            @endif
        </div>
    </form>

    <x-filament-actions::modals />
</x-filament-panels::page>
