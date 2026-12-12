<x-filament-panels::page>
    @if ($safeMode)
        <div role="status" style="padding:.75rem 1rem;border-radius:.75rem;background:rgba(180,83,9,.1);color:rgb(146,64,14)">{{ __('plugins.safe_mode_on') }}</div>
    @endif
    <div class="qa-features">
        @foreach ($features as $feature)
            <div class="qa-card qa-feature" wire:key="feature-{{ $feature['slug'] }}">
                <div class="qa-feature-head">
                    <span class="qa-chip">{{ \Filament\Support\generate_icon_html($feature['icon']) }}</span>
                    <div style="min-width:0;flex:1">
                        <h3 class="qa-card-title">{{ $feature['name'] }}</h3>
                        @if ($feature['failed'])
                            <span class="qa-pill qa-pill-warning">{{ __('admin.features.stopped') }}</span>
                        @elseif ($feature['paused'])
                            <span class="qa-pill qa-pill-warning">{{ __('admin.features.paused') }}</span>
                        @elseif ($feature['active'])
                            <span class="qa-pill qa-pill-success">{{ __('admin.features.on') }}</span>
                        @else
                            <span class="qa-pill qa-pill-gray">{{ __('admin.features.off') }}</span>
                        @endif
                    </div>
                    <button type="button" role="switch" aria-checked="{{ $feature['active'] ? 'true' : 'false' }}" aria-label="{{ $feature['name'] }}"
                        class="qa-switch" wire:click="toggle('{{ $feature['slug'] }}')" wire:loading.attr="disabled"
                        @if ($feature['active']) wire:confirm="{{ __('admin.features.confirm_off', ['name' => $feature['name']]) }}" @endif>
                        <span></span>
                    </button>
                </div>
                @if ($feature['description'])
                    <p class="qa-feature-text">{{ $feature['description'] }}</p>
                @endif
                <div class="qa-feature-actions">
                    @if ($feature['manageUrl'])
                        <a href="{{ $feature['manageUrl'] }}" class="qa-btn">{{ __('admin.features.open') }}</a>
                    @endif
                    @if ($feature['settingsUrl'])
                        <a href="{{ $feature['settingsUrl'] }}" class="qa-btn">{{ __('admin.features.settings') }}</a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</x-filament-panels::page>
