<x-filament-panels::page>
    @php($t = fn (string $key, array $replace = []) => __('security.integrity.'.$key, $replace))
    <x-filament::section>
        @if ($result === [])
            <p style="margin:0">{{ $t('never') }}</p>
        @else
            @php($problems = \App\Core\Security\FileIntegrity::problems($result))
            <p style="margin:0 0 .5rem;font-weight:600">
                @if (($result['status'] ?? '') === 'no_manifest')
                    {{ $t('no_manifest') }}
                @elseif ($problems > 0)
                    {{ $t('problems', ['count' => $problems]) }}
                @else
                    {{ $t('ok', ['version' => $result['version'] ?? '']) }}
                @endif
            </p>
            <p style="margin:0;font-size:.875rem;opacity:.75">
                {{ $t('last_checked', ['date' => qalam_date(\Illuminate\Support\Carbon::parse($result['checked_at'] ?? 'now'), true)]) }}
                @if (($result['status'] ?? '') !== 'no_manifest')
                    · {{ $t('signature') }}: {{ $t('signature_'.($result['signature'] ?? 'unsigned')) }}
                @endif
            </p>
        @endif
    </x-filament::section>

    @foreach (['suspicious', 'changed', 'missing', 'unknown'] as $kind)
        @if (! empty($result[$kind]))
            <x-filament::section :heading="$t($kind).' ('.($result['counts'][$kind] ?? count($result[$kind])).')'" collapsible>
                <ul style="margin:0;padding-inline-start:1.25rem;font-size:.875rem;font-family:ui-monospace,monospace" dir="ltr">
                    @foreach ($result[$kind] as $path)
                        <li>{{ $path }}</li>
                    @endforeach
                </ul>
                @if (($result['counts'][$kind] ?? 0) > count($result[$kind]))
                    <p style="margin:.5rem 0 0;font-size:.875rem">{{ $t('more', ['count' => $result['counts'][$kind] - count($result[$kind])]) }}</p>
                @endif
            </x-filament::section>
        @endif
    @endforeach
</x-filament-panels::page>
