<x-filament-panels::page>
    @unless ($this->marketLoaded)
        <div wire:init="loadMarket" hidden></div>
    @endunless
    @if (\App\Filament\Clusters\MaintenanceTools::isSuperAdmin())
    <x-filament::section>
        <x-slot name="heading">{{ __('themes.upload') }}</x-slot>
        <form wire:submit="installPackage" style="display:flex;flex-direction:column;gap:1rem">
            {{ $this->form }}
            @include('admin.unsigned-package')
            <div><x-filament::button type="submit">{{ __('plugins.install') }}</x-filament::button></div>
        </form>
    </x-filament::section>
    @endif

    @foreach ($themes as $theme)
        <x-filament::section>
            <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:flex-start">
                <div style="flex:1;min-width:240px">
                    <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
                        <strong style="font-size:1.05rem">{{ $theme['name'] }}</strong>
                        <x-filament::badge color="gray">{{ $theme['version'] }}</x-filament::badge>
                        @if ($theme['active'])
                            <x-filament::badge color="success">{{ __('themes.is_active') }}</x-filament::badge>
                        @endif
                        @if ($theme['parent'])
                            <x-filament::badge color="info">{{ __('themes.child_of', ['parent' => $theme['parent']]) }}</x-filament::badge>
                        @endif
                        @if ($theme['market']['update'] ?? false)
                            <x-filament::badge color="info" icon="heroicon-o-arrow-up-circle"><bdi>{{ __('market.update_available', ['version' => $theme['market']['latest']]) }}</bdi></x-filament::badge>
                        @endif
                        @if ($theme['market']['notice'] ?? null)
                            <x-filament::badge color="warning">{{ __('market.deprecated') }}</x-filament::badge>
                        @endif
                        @if (($theme['market']['advisories'] ?? []) !== [])
                            <x-filament::badge color="danger" icon="heroicon-o-shield-exclamation">{{ __('market.advisory') }}</x-filament::badge>
                        @endif
                        @if ($theme['market']['withdrawn'] ?? null)
                            <x-filament::badge color="danger" icon="heroicon-o-exclamation-triangle">{{ __('market.'.$theme['market']['withdrawn']) }}</x-filament::badge>
                        @endif
                    </div>
                    @if ($theme['description'])
                        <p style="margin:.4rem 0 0;opacity:.75">{{ $theme['description'] }}</p>
                    @endif
                    @if ($theme['notes'])
                        <details style="margin:.4rem 0 0;font-size:.85rem"><summary style="cursor:pointer">{{ __('themes.setup_notes') }}</summary><p style="margin:.3rem 0 0;opacity:.8">{{ $theme['notes'] }}</p></details>
                    @endif
                    @if ($theme['author'])
                        <p style="margin:.25rem 0 0;font-size:.85rem;opacity:.6">{{ __('plugins.by', ['author' => $theme['author']]) }}</p>
                    @endif
                    @if ($theme['market'])
                        @include('admin.partials.market-status', ['changes' => $theme['market']['changes'], 'notice' => $theme['market']['notice'], 'withdrawn' => $theme['market']['withdrawn'] ?? null, 'advisories' => $theme['market']['advisories'] ?? []])
                        @if ($theme['market']['update'] &&\App\Filament\Pages\Marketplace::canAccess())
                            <p style="margin:.4rem 0 0;font-size:.85rem"><x-filament::link :href="\App\Filament\Pages\Marketplace::getUrl()" size="sm">{{ __('market.go_to_updates') }}</x-filament::link></p>
                        @endif
                    @endif
                </div>
                <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                    @if ($theme['active'])
                        <x-filament::button tag="a" color="gray" :href="\App\Filament\Pages\ThemeCustomizer::getUrl()">{{ __('themes.customize') }}</x-filament::button>
                    @else
                        <x-filament::button wire:click="activate('{{ $theme['slug'] }}')">{{ __('plugins.activate') }}</x-filament::button>
                    @endif
                    @if ($theme['deletable'])
                        @if ($theme['previous'])
                            <x-filament::button color="gray" icon="heroicon-o-arrow-uturn-left" wire:click="rollback('{{ $theme['slug'] }}')" wire:loading.attr="disabled" wire:target="rollback" wire:confirm="{{ __('plugins.rollback.confirm', ['version' => $theme['previous']]) }}">{{ __('plugins.rollback.action', ['version' => $theme['previous']]) }}</x-filament::button>
                        @endif
                        <x-filament::button color="danger" wire:click="delete('{{ $theme['slug'] }}')" wire:confirm="{{ __('themes.confirm_delete') }}">{{ __('themes.delete') }}</x-filament::button>
                    @endif
                    @php($report = ($this->reportAction)(['slug' => $theme['slug']]))
                    @if ($report->isVisible())
                        {{ $report }}
                    @endif
                </div>
            </div>
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
