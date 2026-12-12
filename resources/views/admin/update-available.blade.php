<div role="{{ $security ? 'alert' : 'status' }}" class="qa-update-notice {{ $security ? 'qa-update-notice-security' : '' }}">
    <span class="qa-update-notice-text">
        <strong>{{ __($security ? 'updates.banner_security' : 'updates.banner', ['version' => $version]) }}</strong>
    </span>
    <span class="qa-update-notice-actions">
        <a href="{{ \App\Filament\Pages\Updates::getUrl() }}" class="qa-btn">{{ __('updates.banner_open') }}</a>
        @unless ($security)
            <form method="POST" action="{{ route('admin.update-notice.dismiss') }}">
                @csrf
                <button type="submit" class="qa-update-notice-close" aria-label="{{ __('updates.banner_dismiss') }}" title="{{ __('updates.banner_dismiss') }}">&times;</button>
            </form>
        @endunless
    </span>
</div>
