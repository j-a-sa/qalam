@php($status = $this->status())
<x-filament-panels::page>
    <x-filament::section :heading="__('search.index')">
        <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem">
            <div><dt style="font-size:.8rem;opacity:.7">{{ __('search.active_engine') }}</dt><dd style="font-weight:600">{{ $status['engine'] }}</dd></div>
            <div><dt style="font-size:.8rem;opacity:.7">{{ __('search.state') }}</dt><dd style="font-weight:600">{{ $status['progress'] ? __('search.building') : ($status['ready'] ? __('search.ready') : __('search.not_built')) }}</dd></div>
            <div><dt style="font-size:.8rem;opacity:.7">{{ __('search.documents') }}</dt><dd style="font-weight:600">{{ number_format($status['documents']) }}</dd></div>
            <div><dt style="font-size:.8rem;opacity:.7">{{ __('search.words') }}</dt><dd style="font-weight:600">{{ number_format($status['words']) }}</dd></div>
            <div><dt style="font-size:.8rem;opacity:.7">{{ __('search.database_mode') }}</dt><dd style="font-weight:600">{{ $status['fulltext'] ? 'FULLTEXT' : 'LIKE' }}</dd></div>
        </dl>

        @if ($status['progress'])
            <div style="margin-top:1rem" @if ($rebuilding) wire:poll.1s="continueRebuild" @endif>
                <div style="height:.5rem;border-radius:999px;background:rgba(127,127,127,.2);overflow:hidden">
                    <div style="height:100%;width:{{ $status['progress']['percent'] }}%;background:var(--primary-500,#0f3d3e)"></div>
                </div>
                <p style="margin-top:.5rem;font-size:.85rem;opacity:.8">{{ __('search.progress', ['done' => number_format($status['progress']['done']), 'total' => number_format($status['progress']['total'])]) }}</p>
            </div>
        @elseif (! $status['ready'])
            <p style="margin-top:1rem;font-size:.85rem;opacity:.8">{{ __('search.not_built_help') }}</p>
        @endif

        <div style="margin-top:1rem;display:flex;gap:.5rem;flex-wrap:wrap">
            @if ($status['progress'] && ! $rebuilding)
                <x-filament::button wire:click="rebuild" icon="heroicon-o-play">{{ __('search.continue') }}</x-filament::button>
            @elseif (! $status['progress'])
                <x-filament::button wire:click="rebuild" icon="heroicon-o-arrow-path">{{ __('search.rebuild') }}</x-filament::button>
            @endif
            @if ($status['progress'])
                <x-filament::button wire:click="cancelRebuild" color="gray">{{ __('search.cancel') }}</x-filament::button>
            @endif
        </div>
    </x-filament::section>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:1.5rem">
        {{ $this->form }}

        <div>
            <x-filament::button type="submit">{{ __('search.save') }}</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
