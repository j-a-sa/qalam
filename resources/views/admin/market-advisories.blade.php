@php
    $severe = collect($items)->contains(fn ($item) => in_array($item['severity'], ['high', 'critical'], true));
@endphp
<div role="alert" style="padding:.75rem 1rem;border-radius:.75rem;margin-bottom:1rem;{{ $severe ? 'background:rgba(220,38,38,.08);color:rgb(185,28,28)' : 'background:rgba(217,119,6,.1);color:rgb(146,64,14)' }}">
    <strong>{{ __('market.advisory_banner') }}</strong>
    <ul style="margin:.4rem 0 0;padding-inline-start:1.2rem;display:flex;flex-direction:column;gap:.25rem">
        @foreach ($items as $item)
            @php
                $name = $item['type'] === 'plugin'
                    ? (app(\App\Plugins\PluginManager::class)->manifest($item['slug'])?->name() ?? $item['slug'])
                    : (app(\App\Themes\ThemeManager::class)->find($item['slug'])?->name() ?? $item['slug']);
                $url = $item['type'] === 'plugin' ? \App\Filament\Pages\Plugins\ManagePlugins::getUrl() : \App\Filament\Pages\ManageThemes::getUrl();
            @endphp
            <li>
                <strong>{{ $name }}</strong> ({{ __('market.severity.'.$item['severity']) }}): {{ $item['title'] }}
                — {{ $item['fixed_in'] ? __('market.advisory_fixed_in', ['version' => $item['fixed_in']]) : __('market.advisory_no_fix') }}
                — <a href="{{ $url }}" style="text-decoration:underline">{{ __('plugins.review') }}</a>
            </li>
        @endforeach
    </ul>
</div>
