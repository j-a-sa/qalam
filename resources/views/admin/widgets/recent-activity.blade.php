<x-filament-widgets::widget>
    <div class="qa-card">
        <div class="qa-card-head">
            <h3 class="qa-card-title">{{ __('dashboard.activity.heading') }}</h3>
        </div>
        @php($entries = $this->entries())
        @if ($entries === [])
            <p class="qa-empty">{{ __('dashboard.activity.empty') }}</p>
        @else
            <ul class="qa-activity">
                @foreach ($entries as $entry)
                    <li>
                        <span class="qa-activity-dot {{ $entry['ok'] ? 'qa-ok' : '' }}" aria-hidden="true"></span>
                        <span style="min-width:0">
                            <span style="display:block;overflow-wrap:anywhere">{{ $entry['text'] }}</span>
                            <span class="qa-time">{{ $entry['at']->locale(app()->getLocale())->diffForHumans() }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-filament-widgets::widget>
