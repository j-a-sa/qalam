<x-filament-widgets::widget>
    <div class="qa-stats">
        @foreach ($this->cards() as $card)
            @php($points = \App\Filament\Widgets\StatsOverview::sparkline($card['series']))
            <a @if ($card['url']) href="{{ $card['url'] }}" @endif class="qa-card" style="display:block;padding:1rem 1.1rem">
                <div class="qa-stat-head">
                    <span class="qa-chip">{{ \Filament\Support\generate_icon_html($card['icon']) }}</span>
                    <span>{{ $card['label'] }}</span>
                </div>
                <div class="qa-stat-row">
                    <div style="min-width:0">
                        <div class="qa-stat-value">{{ is_int($card['value']) ? \Illuminate\Support\Number::format($card['value'], locale: app()->getLocale()) : $card['value'] }}</div>
                        @if ($card['note'])
                            <span class="qa-delta {{ $card['tone'] === 'warning' ? 'qa-delta-down' : 'qa-delta-flat' }}">{{ $card['note'] }}</span>
                        @elseif ($card['delta'] !== null)
                            <span class="qa-delta {{ $card['delta'] > 0 ? 'qa-delta-up' : ($card['delta'] < 0 ? 'qa-delta-down' : 'qa-delta-flat') }}">{{ $card['delta'] > 0 ? __('dashboard.delta.up', ['count' => $card['delta']]) : ($card['delta'] < 0 ? __('dashboard.delta.down', ['count' => abs($card['delta'])]) : __('dashboard.delta.flat')) }}</span>
                        @endif
                    </div>
                    @if ($points)
                        <svg class="qa-spark" viewBox="0 0 84 30" preserveAspectRatio="none" aria-hidden="true">
                            <polyline points="{{ $points }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>
                        </svg>
                    @endif
                </div>
            </a>
        @endforeach
    </div>
</x-filament-widgets::widget>
