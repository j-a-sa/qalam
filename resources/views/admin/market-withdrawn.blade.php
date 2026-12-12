<div role="alert" style="padding:.75rem 1rem;border-radius:.75rem;background:rgba(220,38,38,.08);color:rgb(185,28,28);margin-bottom:1rem">
    <strong>{{ __('market.withdrawn_banner') }}</strong>
    <ul style="margin:.4rem 0 0;padding-inline-start:1.2rem">
        @foreach ($items as $item)
            @php
                $name = $item['type'] === 'plugin'
                    ? (app(\App\Plugins\PluginManager::class)->manifest($item['slug'])?->name() ?? $item['slug'])
                    : (app(\App\Themes\ThemeManager::class)->find($item['slug'])?->name() ?? $item['slug']);
                $url = $item['type'] === 'plugin' ? \App\Filament\Pages\Plugins\ManagePlugins::getUrl() : \App\Filament\Pages\ManageThemes::getUrl();
            @endphp
            <li>{{ $name }} ({{ __('market.'.$item['reason']) }}) — <a href="{{ $url }}" style="text-decoration:underline">{{ __('plugins.review') }}</a></li>
        @endforeach
    </ul>
</div>
