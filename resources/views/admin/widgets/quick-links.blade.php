<x-filament-widgets::widget>
    <div class="qa-card">
        <div class="qa-card-head">
            <h3 class="qa-card-title">{{ __('dashboard.quick.heading') }}</h3>
        </div>
        <div class="qa-tiles">
            @foreach ($this->links() as $link)
                <a href="{{ $link['url'] }}" class="qa-tile" @if ($link['external'] ?? false) target="_blank" rel="noopener" @endif>
                    <span class="qa-chip">{{ \Filament\Support\generate_icon_html($link['icon']) }}</span>
                    <span>{{ $link['label'] }}</span>
                </a>
            @endforeach
        </div>
    </div>
</x-filament-widgets::widget>
