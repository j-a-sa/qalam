@php
    $maintenance = app(\App\Core\Maintenance\MaintenanceMode::class);
    $mode = $maintenance->mode();
@endphp
@if ($mode !== 'off')
    @php
        $label = $maintenance->isAutomatic() ? __('maintenance.badge.automatic') : __('maintenance.badge.'.$mode);
        $url = \App\Filament\Pages\MaintenanceTools\MaintenanceMode::canAccess() ? \App\Filament\Pages\MaintenanceTools\MaintenanceMode::getUrl() : null;
    @endphp
    <{{ $url ? 'a' : 'span' }} @if ($url) href="{{ $url }}" @endif
        class="qalam-maintenance-badge"
        data-maintenance-mode="{{ $mode }}"
        title="{{ $label }}"
        style="display:inline-flex;align-items:center;gap:.4rem;margin-inline:.5rem;padding:.3rem .75rem;border-radius:999px;background:rgba(217,119,6,.15);color:rgb(180,83,9);font-size:.8rem;font-weight:600;white-space:nowrap;text-decoration:none">
        <span aria-hidden="true" style="width:.5rem;height:.5rem;border-radius:999px;background:rgb(217,119,6)"></span>
        {{ $label }}
    </{{ $url ? 'a' : 'span' }}>
@endif
