<x-filament-panels::page>
    @php($summary = $this->summary())
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:1rem">
        @foreach ($summary['cards'] as $key => $value)
            <x-filament::section>
                <div style="font-size:.85rem;opacity:.7">{{ __('qalam-image-optimizer::messages.stat_'.$key) }}</div>
                <div style="font-size:1.5rem;font-weight:700;margin-top:.25rem">{{ $value }}</div>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section :heading="__('qalam-image-optimizer::messages.support')">
        <div style="display:flex;gap:1.5rem;flex-wrap:wrap">
            @foreach ($summary['support'] as $name => $ok)
                <span style="display:inline-flex;gap:.4rem;align-items:center">
                    <span style="width:.6rem;height:.6rem;border-radius:50%;background:{{ $ok ? '#16a34a' : '#dc2626' }}"></span>
                    {{ $name }}: {{ $ok ? __('qalam-image-optimizer::messages.available') : __('qalam-image-optimizer::messages.unavailable') }}
                </span>
            @endforeach
        </div>
        @unless ($summary['support']['AVIF'])
            <p style="margin-top:.75rem;font-size:.875rem;opacity:.7">{{ __('qalam-image-optimizer::messages.avif_note') }}</p>
        @endunless
    </x-filament::section>

    @if ($summary['errors'] !== [])
        <x-filament::section :heading="__('qalam-image-optimizer::messages.errors')">
            <ul style="display:grid;gap:.4rem;font-size:.875rem">
                @foreach ($summary['errors'] as $error)
                    <li><code dir="ltr">{{ $error['path'] }}</code> — {{ $error['error'] }}</li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
</x-filament-panels::page>
