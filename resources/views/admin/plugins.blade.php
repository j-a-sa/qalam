<x-filament-panels::page>
    @unless ($this->marketLoaded)
        <div wire:init="loadMarket" hidden></div>
    @endunless
    @if ($safeMode)
        <div style="padding:.75rem 1rem;border-radius:.5rem;background:rgba(217,119,6,.1);color:rgb(180,83,9)">{{ __('plugins.safe_mode_on') }}</div>
    @endif

    <div wire:loading.flex wire:target="activate, deactivate, activateSelected, deactivateSelected, uninstall, uninstallSelected, rollback, updateFromMarket, installPackage" role="status" aria-live="polite" style="position:fixed;inset-inline:0;bottom:1.5rem;z-index:50;margin-inline:auto;width:max-content;max-width:calc(100vw - 2rem);align-items:center;gap:.6rem;padding:.75rem 1.1rem;border-radius:.75rem;background:rgb(15,23,42);color:#fff;box-shadow:0 10px 30px rgba(0,0,0,.25)">
        <x-filament::loading-indicator style="width:1.25rem;height:1.25rem" />
        <span>{{ __('plugins.working') }}</span>
    </div>

    @if (\App\Filament\Clusters\MaintenanceTools::isSuperAdmin())
    <x-filament::section>
        <x-slot name="heading">{{ __('plugins.upload') }}</x-slot>
        <form wire:submit="installPackage" style="display:flex;flex-direction:column;gap:1rem">
            {{ $this->form }}
            @include('admin.unsigned-package')
            <div><x-filament::button type="submit">{{ __('plugins.install') }}</x-filament::button></div>
        </form>
    </x-filament::section>
    @endif

    @if ($plugins !== [])
        <x-filament::section compact style="position:sticky;top:4.5rem;z-index:10">
            <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
            <label style="display:inline-flex;align-items:center;gap:.5rem;cursor:pointer">
                <x-filament::input.checkbox wire:click="toggleAll" :checked="count($selected) === count($plugins)" />
                <span>{{ count($selected) ? __('plugins.bulk.selected', ['count' => count($selected)]) : __('plugins.bulk.select_all') }}</span>
            </label>
            @if (count($selected))
                <x-filament::button size="sm" wire:click="activateSelected" icon="heroicon-o-bolt">{{ __('plugins.bulk.activate') }}</x-filament::button>
                <x-filament::button size="sm" color="warning" wire:click="deactivateSelected" icon="heroicon-o-pause">{{ __('plugins.bulk.deactivate') }}</x-filament::button>
                <x-filament::button size="sm" color="danger" wire:click="uninstallSelected" wire:confirm="{{ __('plugins.bulk.confirm_uninstall', ['count' => count($selected)]) }}" icon="heroicon-o-trash">{{ __('plugins.bulk.uninstall') }}</x-filament::button>
                <x-filament::link tag="button" color="gray" size="sm" wire:click="$set('selected', [])">{{ __('plugins.bulk.clear') }}</x-filament::link>
            @endif
            </div>
        </x-filament::section>
    @endif

    @forelse ($plugins as $plugin)
        <x-filament::section wire:key="plugin-{{ $plugin['slug'] }}">
            <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:flex-start">
                <label style="padding-top:.2rem;cursor:pointer" aria-label="{{ $plugin['name'] }}">
                    <x-filament::input.checkbox wire:model.live="selected" value="{{ $plugin['slug'] }}" />
                </label>
                <div style="flex:1;min-width:240px">
                    <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
                        <strong style="font-size:1.05rem">{{ $plugin['name'] }}</strong>
                        <x-filament::badge color="gray">{{ $plugin['version'] }}</x-filament::badge>
                        <x-filament::badge :color="match ($plugin['status']) { 'active' => 'success', 'failed' => 'danger', default => 'gray' }">
                            {{ __('plugins.status.'.$plugin['status']) }}
                        </x-filament::badge>
                        @if ($plugin['core'])
                            <x-filament::badge color="primary" icon="heroicon-o-cube" :tooltip="__('plugins.built_in_help')">{{ __('plugins.built_in') }}</x-filament::badge>
                        @endif
                        @if ($plugin['market']['update'] ?? false)
                            <x-filament::badge color="info" icon="heroicon-o-arrow-up-circle"><bdi>{{ __('market.update_available', ['version' => $plugin['market']['latest']]) }}</bdi></x-filament::badge>
                        @endif
                        @if ($plugin['market']['notice'] ?? null)
                            <x-filament::badge color="warning">{{ __('market.deprecated') }}</x-filament::badge>
                        @endif
                        @if (($plugin['market']['advisories'] ?? []) !== [])
                            <x-filament::badge color="danger" icon="heroicon-o-shield-exclamation">{{ __('market.advisory') }}</x-filament::badge>
                        @endif
                        @if ($plugin['market']['withdrawn'] ?? null)
                            <x-filament::badge color="danger" icon="heroicon-o-exclamation-triangle">{{ __('market.'.$plugin['market']['withdrawn']) }}</x-filament::badge>
                        @endif
                    </div>
                    @if ($plugin['description'])
                        <p style="margin:.4rem 0 0;opacity:.75">{{ $plugin['description'] }}</p>
                    @endif
                    @if ($plugin['author'])
                        <p style="margin:.25rem 0 0;font-size:.85rem;opacity:.6">{{ __('plugins.by', ['author' => $plugin['author']]) }}</p>
                    @endif
                    @if ($plugin['permissions'] !== [])
                        <p style="margin:.25rem 0 0;font-size:.85rem;opacity:.6">{{ __('plugins.permissions.uses', ['list' => \App\Plugins\PluginPermissions::names($plugin['permissions'])]) }}</p>
                    @endif
                    @if ($plugin['exceeded'] !== [])
                        <div role="alert" style="margin:.5rem 0 0;padding:.5rem .65rem;border-radius:.5rem;background:rgba(217,119,6,.1);color:rgb(180,83,9);font-size:.85rem">{{ __('plugins.permissions.exceeded', ['list' => \App\Plugins\PluginPermissions::names($plugin['exceeded'])]) }}</div>
                    @endif
                    @if ($plugin['status'] === 'failed')
                        <div role="alert" style="margin:.5rem 0 0;padding:.5rem .65rem;border-radius:.5rem;background:rgba(220,38,38,.08);color:rgb(185,28,28);font-size:.85rem">
                            <p style="margin:0"><strong>{{ __('plugins.failed_title') }}</strong> {{ $plugin['failedAt'] ? __('plugins.failed_explain_when', ['when' => $plugin['failedAt']->diffForHumans()]) : __('plugins.failed_explain') }}</p>
                            @if ($plugin['error'])
                                @include('admin.partials.plugin-error', ['detail' => $plugin['errorDetail']])
                            @endif
                            <p style="margin:.35rem 0 0">{{ $plugin['core'] ? __('plugins.failed_next_core') : __('plugins.failed_next') }}</p>
                        </div>
                    @elseif ($plugin['status'] === 'active' && $plugin['error'])
                        <div role="alert" style="margin:.5rem 0 0;padding:.5rem .65rem;border-radius:.5rem;background:rgba(217,119,6,.08);color:rgb(180,83,9);font-size:.85rem">
                            <p style="margin:0"><strong>{{ __('plugins.hook_errors_title') }}</strong></p>
                            @include('admin.partials.plugin-error', ['detail' => $plugin['errorDetail']])
                        </div>
                    @endif
                    @foreach ($plugin['requirements'] as $requirement)
                        <p style="margin:.4rem 0 0;color:rgb(180,83,9);font-size:.85rem">{{ $requirement }}</p>
                    @endforeach
                    @if ($plugin['market'])
                        @include('admin.partials.market-status', ['changes' => $plugin['market']['changes'], 'notice' => $plugin['market']['notice'], 'withdrawn' => $plugin['market']['withdrawn'] ?? null, 'advisories' => $plugin['market']['advisories'] ?? []])
                    @endif
                </div>

                <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                    @if ($plugin['market']['update'] ?? false)
                        <x-filament::button color="info" icon="heroicon-o-arrow-path" wire:click="updateFromMarket('{{ $plugin['slug'] }}')" wire:loading.attr="disabled" wire:target="updateFromMarket('{{ $plugin['slug'] }}')">{{ __('market.update') }}</x-filament::button>
                    @endif
                    @if ($plugin['status'] === 'active')
                        @if ($plugin['settingsUrl'])
                            <x-filament::button tag="a" color="gray" :href="$plugin['settingsUrl']">{{ __('plugins.settings') }}</x-filament::button>
                        @endif
                        @if ($plugin['manageUrl'])
                            <x-filament::button tag="a" color="gray" :href="$plugin['manageUrl']">{{ __('plugins.manage') }}</x-filament::button>
                        @endif
                        <x-filament::button color="warning" wire:click="deactivate('{{ $plugin['slug'] }}')" wire:loading.attr="disabled">{{ __('plugins.deactivate') }}</x-filament::button>
                    @else
                        <x-filament::button wire:click="activate('{{ $plugin['slug'] }}')" wire:loading.attr="disabled" :disabled="$plugin['requirements'] !== []">{{ $plugin['status'] === 'failed' ? __('plugins.retry') : __('plugins.activate') }}</x-filament::button>
                        @unless ($plugin['core'])
                            <x-filament::button color="danger" wire:click="uninstall('{{ $plugin['slug'] }}')" wire:confirm="{{ __('plugins.confirm_uninstall') }}">{{ __('plugins.uninstall') }}</x-filament::button>
                        @endunless
                    @endif
                    @if ($plugin['previous'] && ! $plugin['core'])
                        <x-filament::button color="gray" icon="heroicon-o-arrow-uturn-left" wire:click="rollback('{{ $plugin['slug'] }}')" wire:loading.attr="disabled" wire:target="rollback" wire:confirm="{{ __('plugins.rollback.confirm', ['version' => $plugin['previous']]) }}">{{ __('plugins.rollback.action', ['version' => $plugin['previous']]) }}</x-filament::button>
                    @endif
                    @unless ($plugin['core'])
                        @php($report = ($this->reportAction)(['slug' => $plugin['slug'], 'failure' => $plugin['status'] === 'failed']))
                        @if ($report->isVisible())
                            {{ $report }}
                        @endif
                    @endunless
                </div>
            </div>
        </x-filament::section>
    @empty
        <x-filament::section>{{ __('plugins.none') }}</x-filament::section>
    @endforelse
</x-filament-panels::page>
