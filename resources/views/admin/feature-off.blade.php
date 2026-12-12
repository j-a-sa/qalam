<div class="qa-feature-off" role="status" style="padding:.75rem 1rem;border-radius:.75rem;background:rgba(180,83,9,.1);color:rgb(146,64,14);display:flex;justify-content:space-between;gap:1rem;align-items:center;flex-wrap:wrap">
    <span>{{ __('admin.feature_off.notice', ['name' => $label]) }}</span>
    @if ($url)
        <a href="{{ $url }}" style="text-decoration:underline;font-weight:600">{{ __('admin.feature_off.turn_on') }}</a>
    @endif
</div>
