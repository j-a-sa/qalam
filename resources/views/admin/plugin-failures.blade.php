@if (count($failed))
    <div style="padding:.75rem 1rem;border-radius:.75rem;background:rgba(220,38,38,.08);color:rgb(185,28,28);margin-bottom:1rem">
        <strong>{{ __('plugins.failed_notice') }}</strong>
        <ul style="margin:.4rem 0 0;padding-inline-start:1.2rem">
            @foreach ($failed as $record)
                <li>{{ app(\App\Plugins\PluginManager::class)->manifest($record->slug)?->name() ?? $record->slug }}@if ($record->failed_at) ({{ $record->failed_at->diffForHumans() }})@endif: {{ \Illuminate\Support\Str::limit((string) $record->last_error, 160) }} — <a href="{{ \App\Filament\Pages\Plugins\ManagePlugins::getUrl() }}" style="text-decoration:underline">{{ __('plugins.failed_review') }}</a></li>
            @endforeach
        </ul>
    </div>
@endif
@if (count($degraded ?? []))
    <div style="padding:.75rem 1rem;border-radius:.75rem;background:rgba(217,119,6,.1);color:rgb(146,64,14);margin-bottom:1rem">
        <strong>{{ __('plugins.degraded_notice') }}</strong>
        <ul style="margin:.4rem 0 0;padding-inline-start:1.2rem">
            @foreach ($degraded as $record)
                <li>{{ app(\App\Plugins\PluginManager::class)->manifest($record->slug)?->name() ?? $record->slug }}: {{ \Illuminate\Support\Str::limit((string) $record->last_error, 200) }} — <a href="{{ \App\Filament\Pages\Plugins\ManagePlugins::getUrl() }}" style="text-decoration:underline">{{ __('plugins.review') }}</a></li>
            @endforeach
        </ul>
    </div>
@endif
