<x-filament-panels::page>
    @php($stats = $this->stats())
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:1rem">
        @foreach ([['cached', $stats['count']], ['fresh', $stats['fresh']], ['size', $stats['size']], ['queue', $stats['queue']]] as [$key, $value])
            <x-filament::section>
                <div style="font-size:.85rem;opacity:.7">{{ __('qalam-cache::messages.stat_'.$key) }}</div>
                <div style="font-size:1.6rem;font-weight:700;margin-top:.25rem">{{ $value }}</div>
            </x-filament::section>
        @endforeach
    </div>
    <form wire:submit="save" style="display:flex;flex-direction:column;gap:1.5rem">
        {{ $this->form }}
        <div style="display:flex;gap:.75rem;flex-wrap:wrap">
            <x-filament::button type="submit">{{ __('qalam-cache::messages.save') }}</x-filament::button>
            @if ($data['cloudflare'] ?? false)
                <x-filament::button type="button" color="gray" wire:click="testCloudflare">{{ __('qalam-cache::messages.cf_test') }}</x-filament::button>
            @endif
            @if ($data['cdn_enabled'] ?? false)
                <x-filament::button type="button" color="gray" wire:click="testCdn">{{ __('qalam-cache::messages.cdn_test') }}</x-filament::button>
            @endif
        </div>
    </form>
</x-filament-panels::page>
