@php($items = \App\Filament\Support\AdminAttention::items())
<a href="{{ url('/') }}" target="_blank" rel="noopener" class="qa-icon-btn" title="{{ __('admin.chrome.view_site') }}" aria-label="{{ __('admin.chrome.view_site') }}">
    {{ \Filament\Support\generate_icon_html('heroicon-o-arrow-top-right-on-square') }}
</a>
<x-filament::dropdown placement="bottom-end" teleport>
    <x-slot name="trigger">
        <button type="button" class="qa-icon-btn" aria-label="{{ __('admin.chrome.notifications') }}" title="{{ __('admin.chrome.notifications') }}">
            {{ \Filament\Support\generate_icon_html('heroicon-o-bell') }}
            @if ($items !== [])
                <span class="qa-dot" aria-hidden="true"></span>
            @endif
        </button>
    </x-slot>
    <div class="qa-notify-panel">
        @forelse ($items as $item)
            @if ($item['url'])
                <a href="{{ $item['url'] }}" class="qa-notify-item">
                    <span class="qa-activity-dot" style="{{ $item['tone'] === 'danger' ? 'background:var(--qa-danger)' : '' }}" aria-hidden="true"></span>
                    <span>{{ $item['text'] }}</span>
                </a>
            @else
                <div class="qa-notify-item">
                    <span class="qa-activity-dot" aria-hidden="true"></span>
                    <span>{{ $item['text'] }}</span>
                </div>
            @endif
        @empty
            <p class="qa-notify-empty">{{ __('admin.chrome.nothing_new') }}</p>
        @endforelse
    </div>
</x-filament::dropdown>
