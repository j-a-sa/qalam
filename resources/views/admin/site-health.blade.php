<x-filament-panels::page>
    <div class="qa-health">
        <div class="qa-card qa-health-summary {{ $problems === 0 ? 'is-ok' : 'is-warning' }}">
            <span class="qa-chip">{{ \Filament\Support\generate_icon_html($problems === 0 ? 'heroicon-o-check-badge' : 'heroicon-o-exclamation-triangle') }}</span>
            <div style="min-width:0;flex:1">
                <h3 class="qa-card-title">{{ $problems === 0 ? __('health.all_good') : trans_choice('health.problems', $problems, ['count' => $problems]) }}</h3>
                @if ($systemInfo)
                    <a href="{{ $systemInfo }}" class="qa-health-link">{{ __('health.system_info') }}</a>
                @endif
            </div>
        </div>
        <ul class="qa-card qa-health-list">
            @foreach ($checks as $check)
                <li class="qa-health-row" wire:key="health-{{ $check['key'] }}">
                    <span class="qa-health-dot is-{{ $check['status'] }}" aria-hidden="true"></span>
                    <div style="min-width:0;flex:1">
                        <div class="qa-health-label">{{ $check['label'] }}</div>
                        <div class="qa-health-detail">{{ $check['detail'] }}</div>
                    </div>
                    <span class="qa-pill {{ ['ok' => 'qa-pill-success', 'warning' => 'qa-pill-warning', 'danger' => 'qa-pill-danger'][$check['status']] }}">{{ __('health.status.'.$check['status']) }}</span>
                    @if ($check['url'])
                        <a href="{{ $check['url'] }}" class="qa-btn">{{ __('health.open') }}</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</x-filament-panels::page>
