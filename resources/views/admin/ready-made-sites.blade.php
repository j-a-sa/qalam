<x-filament-panels::page>
    <x-filament::section>
        <p style="margin:0;opacity:.8">{{ __('kits.intro') }}</p>
        @if ($demo)
            <p style="margin:.5rem 0 0;font-size:.875rem;opacity:.7">{{ __('kits.demo_note') }}</p>
        @endif
    </x-filament::section>

    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:1rem">
        @foreach ($kits as $kit)
            <x-filament::section>
                <div style="display:flex;flex-direction:column;gap:.75rem;height:100%">
                    <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
                        <strong style="font-size:1.1rem">{{ $kit['name'] }}</strong>
                        @if ($kit['current'])
                            <x-filament::badge color="success">{{ __('kits.current') }}</x-filament::badge>
                        @endif
                        @if ($kit['pending'])
                            <x-filament::badge color="warning">{{ __('kits.pending') }}</x-filament::badge>
                        @endif
                    </div>
                    <p style="margin:0;opacity:.75">{{ $kit['description'] }}</p>
                    <p style="margin:0;font-size:.875rem"><span style="opacity:.6">{{ __('kits.theme') }}:</span> {{ $kit['theme'] }}</p>
                    <div>
                        <p style="margin:0 0 .35rem;font-size:.875rem;opacity:.6">{{ __('kits.plugins') }}</p>
                        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                            @foreach ($kit['plugins'] as $plugin)
                                <x-filament::badge :color="$plugin['installed'] ? 'gray' : 'warning'">
                                    {{ $plugin['name'] }}
                                </x-filament::badge>
                            @endforeach
                        </div>
                    </div>
                    <div style="margin-top:auto">
                        <x-filament::button
                            wire:click="apply('{{ $kit['slug'] }}')"
                            wire:confirm="{{ __('kits.confirm', ['name' => $kit['name']]) }}"
                            wire:loading.attr="disabled"
                            :color="$kit['current'] ? 'gray' : 'primary'"
                        >{{ $kit['current'] ? __('kits.apply_again') : __('kits.apply') }}</x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
