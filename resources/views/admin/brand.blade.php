@php
    $siteTitle = trim((string) app(\App\Core\Settings\Settings::class)->get('general.site_title', 'Qalam')) ?: 'Qalam';
    $initial = mb_strtoupper(mb_substr($siteTitle, 0, 1));
@endphp
<span class="qa-brand">
    <span class="qa-brand-mark" aria-hidden="true">{{ $initial }}</span>
    <span class="qa-brand-name">{{ $siteTitle }}</span>
</span>
