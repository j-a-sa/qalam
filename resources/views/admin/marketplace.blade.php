<x-filament-panels::page>
    @if ($staleSince && ! $error)
        <div role="status" style="padding:.75rem 1rem;border-radius:.5rem;background:rgba(217,119,6,.1);color:rgb(180,83,9)">{{ __('market.stale', ['time' => $staleSince]) }}</div>
    @endif

    @if ($updates !== [])
        <x-filament::section>
            <x-slot name="heading">{{ __('market.updates_available', ['count' => count($updates)]) }}</x-slot>
            <x-slot name="afterHeader">
                <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                    @if (count($selectedUpdates))
                        <x-filament::button size="sm" color="gray" wire:click="updateSelected" wire:target="updateSelected" icon="heroicon-o-arrow-path">{{ __('market.update_selected', ['count' => count($selectedUpdates)]) }}</x-filament::button>
                    @endif
                    <x-filament::button size="sm" wire:click="updateAll" wire:target="updateAll" icon="heroicon-o-arrow-path">{{ __('market.update_all') }}</x-filament::button>
                </div>
            </x-slot>
            <div style="display:flex;flex-direction:column;gap:.6rem">
                @foreach ($updates as $update)
                    <div wire:key="update-{{ $update['type'] }}-{{ $update['slug'] }}">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
                            <label style="display:inline-flex;align-items:center;gap:.6rem;cursor:pointer">
                                <x-filament::input.checkbox wire:model.live="selectedUpdates" value="{{ $update['type'] }}:{{ $update['slug'] }}" />
                                <span><strong>{{ $update['name'] }}</strong> <bdi dir="ltr" style="opacity:.7">{{ $update['installed'] }} → {{ $update['version'] }}</bdi></span>
                            </label>
                            {{-- slug/type are validated by Marketplace::wellFormed (a-z, 0-9, '-'; plugin|theme), so they are safe inside these quotes. --}}
                            <span style="display:inline-flex;gap:.5rem;align-items:center">
                                <x-filament::link tag="button" size="sm" color="gray" wire:click="openDetails('{{ $update['slug'] }}', '{{ $update['type'] }}')">{{ __('market.details') }}</x-filament::link>
                                <x-filament::button size="sm" wire:click="install('{{ $update['slug'] }}', '{{ $update['type'] }}')" wire:loading.attr="disabled" wire:target="install('{{ $update['slug'] }}', '{{ $update['type'] }}')">{{ __('market.update') }}</x-filament::button>
                            </span>
                        </div>
                        @include('admin.partials.market-status', ['changes' => $update['changes'], 'notice' => $update['notice']])
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif

    @if (count($sources) > 1)
        <x-filament::tabs :label="__('market.sources.label')">
            @foreach ($sources as $key => $name)
                <x-filament::tabs.item :active="$this->source === $key" wire:click="setSource('{{ $key }}')" icon="heroicon-o-server-stack">{{ $name }}</x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
    @endif

    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
        <x-filament::tabs>
            @if ($canPlugins)
                <x-filament::tabs.item :active="$type === 'plugin'" wire:click="setType('plugin')" icon="heroicon-o-puzzle-piece">{{ __('market.plugins') }}</x-filament::tabs.item>
            @endif
            @if ($canThemes)
                <x-filament::tabs.item :active="$type === 'theme'" wire:click="setType('theme')" icon="heroicon-o-paint-brush">{{ __('market.themes') }}</x-filament::tabs.item>
            @endif
        </x-filament::tabs>

        <form wire:submit="runSearch" style="display:flex;gap:.5rem;flex:1;max-width:420px">
            <x-filament::input.wrapper style="flex:1">
                <x-filament::input type="search" wire:model="search" placeholder="{{ __('market.search') }}" />
            </x-filament::input.wrapper>
            <x-filament::button type="submit" color="gray" icon="heroicon-o-magnifying-glass">{{ __('market.search_button') }}</x-filament::button>
        </form>
    </div>

    @if ($error)
        <x-filament::section>
            <p style="margin:0">{{ __('market.errors.'.($error === 'unreachable' ? 'unreachable' : 'server')) }}</p>
        </x-filament::section>
    @elseif ($items === [])
        <x-filament::section>
            <p style="margin:0">{{ __('market.empty') }}</p>
        </x-filament::section>
    @else
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:1rem">
            @foreach ($items as $item)
                <x-filament::section wire:key="item-{{ $item['type'] }}-{{ $item['slug'] }}">
                    <div style="display:flex;flex-direction:column;gap:.5rem;min-height:170px">
                        <div style="display:flex;gap:.4rem;flex-wrap:wrap;align-items:center">
                            <strong style="font-size:1.02rem">{{ $item['name'] }}</strong>
                            <x-filament::badge color="gray"><span dir="ltr">{{ $item['version'] }}</span></x-filament::badge>
                            @if ($item['notice'])
                                <x-filament::badge color="warning">{{ __('market.deprecated') }}</x-filament::badge>
                            @else
                                <x-filament::badge color="success">{{ __('market.free') }}</x-filament::badge>
                            @endif
                        </div>
                        <p style="margin:0;opacity:.75;font-size:.9rem;flex:1">{{ $item['summary'] }}</p>
                        @if ($item['notice'])
                            <p role="note" style="margin:0;padding:.5rem .65rem;border-radius:.5rem;background:rgba(217,119,6,.1);color:rgb(180,83,9);font-size:.85rem">
                                <strong>{{ __('market.deprecated') }}:</strong> {{ $item['notice'] }}
                            </p>
                        @endif
                        <p style="margin:0;opacity:.6;font-size:.8rem">
                            {{ __('plugins.by', ['author' => $item['developer']]) }} · {{ __('market.downloads', ['count' => number_format($item['downloads'])]) }}
                            @if ($item['installs'] > 0) · {{ __('market.active_sites', ['count' => number_format($item['installs'])]) }}@endif
                            @if ($item['rating']) · <span class="qa-mi-stars">★ {{ number_format($item['rating']['average'], 1) }}</span> ({{ number_format($item['rating']['count']) }})@endif
                        </p>
                        <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
                            @if ($item['state'] === 'installed')
                                <x-filament::badge color="success" icon="heroicon-o-check">{{ __('market.installed') }}</x-filament::badge>
                            @elseif ($item['state'] === 'builtin')
                                <x-filament::badge color="primary" icon="heroicon-o-cube">{{ __('plugins.built_in') }}</x-filament::badge>
                            @elseif ($item['allowed'] && ! ($item['notice'] && $item['state'] === 'install'))
                                {{-- slug/type are validated by Marketplace::wellFormed before they reach this JS expression. --}}
                                <x-filament::button size="sm" wire:click="install('{{ $item['slug'] }}', '{{ $item['type'] }}')" wire:loading.attr="disabled" wire:target="install('{{ $item['slug'] }}', '{{ $item['type'] }}')">
                                    {{ $item['state'] === 'update' ? __('market.update') : __('market.install') }}
                                </x-filament::button>
                            @endif
                            <x-filament::link tag="button" size="sm" color="gray" wire:click="openDetails('{{ $item['slug'] }}', '{{ $item['type'] }}')">{{ __('market.details') }}</x-filament::link>
                        </div>
                    </div>
                </x-filament::section>
            @endforeach
        </div>

        @if (($meta['last_page'] ?? 1) > 1)
            <div style="display:flex;justify-content:space-between;align-items:center">
                <x-filament::button color="gray" size="sm" wire:click="goToPage({{ ($meta['page'] ?? 1) - 1 }})" :disabled="($meta['page'] ?? 1) <= 1">{{ __('market.previous') }}</x-filament::button>
                <span style="opacity:.7">{{ $meta['page'] ?? 1 }} / {{ $meta['last_page'] }}</span>
                <x-filament::button color="gray" size="sm" wire:click="goToPage({{ ($meta['page'] ?? 1) + 1 }})" :disabled="($meta['page'] ?? 1) >= $meta['last_page']">{{ __('market.next') }}</x-filament::button>
            </div>
        @endif
    @endif

    <p style="font-size:.85rem;opacity:.65;margin:0">
        {{ __('market.developers_hint') }}
        <a href="{{ $developerUrl }}" target="_blank" rel="noopener" style="text-decoration:underline">{{ __('market.developers_link') }}</a>
    </p>

    @include('admin.partials.market-item')
</x-filament-panels::page>
