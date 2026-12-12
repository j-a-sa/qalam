<x-filament-widgets::widget>
    <div class="qa-card qa-hero">
        <div style="position:relative;z-index:1;min-width:0">
            <div class="qa-hero-date">{{ $this->date() }}</div>
            <h2 class="qa-hero-title">{{ __('dashboard.hero.greeting', ['name' => auth()->user()?->name]) }}</h2>
            @php($attention = $this->attention())
            <p class="qa-hero-line">
                @if ($attention === [])
                    {{ __('dashboard.lead') }}
                @else
                    {{ __('dashboard.hero.you_have') }}
                    @foreach ($attention as $item)
                        @if (! $loop->first){{ $loop->last ? __('dashboard.hero.and') : __('dashboard.hero.comma') }}@endif<strong class="{{ $item['tone'] === 'warning' ? 'qa-warning-text' : 'qa-tint-text' }}">@if ($item['url'])<a href="{{ $item['url'] }}">{{ $item['text'] }}</a>@else{{ $item['text'] }}@endif</strong>
                    @endforeach{{ __('dashboard.hero.end') }}
                @endif
            </p>
            @php($health = $this->health())
            @if ($health !== [])
                <div class="qa-hero-health">
                    @foreach ($health as $warning)
                        <a href="{{ $warning['url'] }}">{{ \Filament\Support\generate_icon_html('heroicon-m-exclamation-triangle') }}{{ __('dashboard.hero.health', ['check' => $warning['label']]) }}</a>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="qa-hero-actions">
            @foreach ($this->actions() as $action)
                <a href="{{ $action['url'] }}" class="qa-btn {{ $action['primary'] ? 'qa-btn-primary' : '' }}">
                    {{ \Filament\Support\generate_icon_html($action['icon']) }}
                    <span>{{ $action['label'] }}</span>
                </a>
            @endforeach
        </div>
    </div>
</x-filament-widgets::widget>
