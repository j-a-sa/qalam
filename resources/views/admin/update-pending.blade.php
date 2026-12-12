<div style="padding:.75rem 1rem;border-radius:.75rem;background:rgba(220,38,38,.1);color:rgb(185,28,28);margin-bottom:1rem;display:flex;justify-content:space-between;gap:1rem;align-items:center;flex-wrap:wrap">
    <span>{{ __('updates.pending_banner') }}</span>
    <a href="{{ \App\Filament\Pages\Updates::getUrl() }}" style="text-decoration:underline;font-weight:600">{{ __('updates.open_updates') }}</a>
</div>
