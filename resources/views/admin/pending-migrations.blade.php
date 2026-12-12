<div style="padding:.75rem 1rem;border-radius:.75rem;background:rgba(217,119,6,.1);color:rgb(180,83,9);margin-bottom:1rem;display:flex;justify-content:space-between;gap:1rem;align-items:center;flex-wrap:wrap">
    <span>{{ __('updates.database_behind') }}</span>
    <a href="{{ \App\Filament\Pages\Updates::getUrl() }}" style="text-decoration:underline;font-weight:600">{{ __('updates.migrate') }}</a>
</div>
