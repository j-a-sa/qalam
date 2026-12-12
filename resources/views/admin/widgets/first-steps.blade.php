<x-filament-widgets::widget>
    @php($items = $this->items())
    @php($done = count(array_filter($items, fn ($i) => $i['done'])))
    <div class="qa-card qa-steps">
        <div class="qa-card-head">
            <div style="min-width:0;flex:1">
                <h3 class="qa-card-title">{{ __('dashboard.first_steps.heading') }}</h3>
                <p class="qa-steps-count">{{ __('dashboard.first_steps.progress', ['done' => $done, 'total' => count($items)]) }}</p>
            </div>
            <button type="button" class="qa-btn" wire:click="dismiss" wire:confirm="{{ __('dashboard.first_steps.dismiss_confirm') }}">{{ __('dashboard.first_steps.dismiss') }}</button>
        </div>
        <div class="qa-steps-bar" aria-hidden="true"><span style="width: {{ count($items) ? round($done / count($items) * 100) : 0 }}%"></span></div>
        <ul class="qa-steps-list">
            @foreach ($items as $item)
                <li class="qa-step {{ $item['done'] ? 'is-done' : '' }}">
                    <span class="qa-step-mark">{{ \Filament\Support\generate_icon_html($item['done'] ? 'heroicon-m-check' : 'heroicon-m-minus') }}</span>
                    @if (! $item['done'] && $item['url'])
                        <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                    @else
                        <span>{{ $item['label'] }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</x-filament-widgets::widget>
