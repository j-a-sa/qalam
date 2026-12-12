@php($badge = app(\App\Themes\CreditBadge::class))
@if ($badge->enabled())
    <div class="qalam-admin-credit" style="display:block!important;visibility:visible!important;opacity:1!important;text-align:center;padding:1rem 0 1.25rem;font-size:.75rem">
        <a href="{{ \App\Themes\CreditBadge::URL }}" target="_blank" rel="noopener" style="display:inline-flex!important;visibility:visible!important;opacity:.75;align-items:center;gap:.4rem;color:inherit;text-decoration:none">
            <img src="{{ asset('brand/favicon.svg') }}" alt="" width="14" height="14" style="display:inline-block">
            <span>{{ $badge->label() }}</span>
        </a>
    </div>
@endif
