<x-filament-widgets::widget class="qa-recent-content">
    <div class="qa-card">
        <div class="qa-card-head">
            <h3 class="qa-card-title">{{ __('dashboard.recent.heading') }}</h3>
            <a href="{{ $this->allUrl() }}" class="qa-link">{{ __('dashboard.recent.view_all') }}</a>
        </div>
        @php($records = $this->records())
        @if ($records->isEmpty())
            <p class="qa-empty">{{ __('dashboard.recent.empty') }}</p>
        @else
            <div style="overflow-x:auto">
                <table class="qa-table">
                    <thead>
                        <tr>
                            <th>{{ __('content.fields.title') }}</th>
                            <th>{{ __('content.fields.status') }}</th>
                            <th>{{ __('content.fields.updated_at') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($records as $post)
                            <tr wire:key="recent-{{ $post->id }}">
                                <td>
                                    <a href="{{ $this->editUrl($post) }}">{{ \Illuminate\Support\Str::limit($post->title, 60) }}</a>
                                    <span class="qa-sub">{{ $post->type === \App\Models\Post::TYPE_PAGE ? __('content.pages.singular') : __('dashboard.recent.post') }}</span>
                                </td>
                                <td><span class="qa-pill qa-pill-{{ \App\Filament\Widgets\RecentContent::statusTone($post->status) }}">{{ __('content.status.'.$post->status) }}</span></td>
                                <td class="qa-time" title="{{ qalam_admin_date($post->updated_at) }}">{{ $post->updated_at?->locale(app()->getLocale())->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-widgets::widget>
