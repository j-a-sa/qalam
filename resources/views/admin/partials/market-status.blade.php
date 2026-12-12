{{-- Market status for one installed plugin/theme: security advisories, withdrawal, retirement notice and the changelog of pending versions. --}}
@foreach ($advisories ?? [] as $advisory)
    @php
        $severe = in_array($advisory['severity'], ['high', 'critical'], true);
    @endphp
    <div role="alert" style="margin:.5rem 0 0;padding:.5rem .65rem;border-radius:.5rem;font-size:.85rem;{{ $severe ? 'background:rgba(220,38,38,.08);color:rgb(185,28,28)' : 'background:rgba(217,119,6,.1);color:rgb(180,83,9)' }}">
        <p style="margin:0"><strong>{{ __('market.advisory') }} ({{ __('market.severity.'.$advisory['severity']) }}):</strong> {{ $advisory['title'] }}</p>
        @if ($advisory['details'] !== '')
            <p style="margin:.25rem 0 0;white-space:pre-line">{{ $advisory['details'] }}</p>
        @endif
        <p style="margin:.25rem 0 0">
            {{ $advisory['fixed_in'] ? __('market.advisory_fixed_in', ['version' => $advisory['fixed_in']]) : __('market.advisory_no_fix') }}
            @if ($advisory['url'] !== '')
                · <a href="{{ $advisory['url'] }}" target="_blank" rel="noopener noreferrer" style="text-decoration:underline">{{ __('market.advisory_details') }}</a>
            @endif
        </p>
    </div>
@endforeach
@if (! empty($withdrawn))
    <p role="alert" style="margin:.5rem 0 0;padding:.5rem .65rem;border-radius:.5rem;background:rgba(220,38,38,.08);color:rgb(185,28,28);font-size:.85rem">
        <strong>{{ __('market.'.$withdrawn) }}:</strong> {{ __('market.'.$withdrawn.'_help') }}
    </p>
@endif
@if (! empty($notice))
    <p role="note" style="margin:.5rem 0 0;padding:.5rem .65rem;border-radius:.5rem;background:rgba(217,119,6,.1);color:rgb(180,83,9);font-size:.85rem">
        <strong>{{ __('market.deprecated') }}:</strong> {{ $notice }}
    </p>
@endif
@if (! empty($changes))
    <details style="margin:.5rem 0 0;font-size:.875rem">
        <summary style="cursor:pointer;opacity:.8">{{ __('market.whats_new') }}</summary>
        <ol style="list-style:none;margin:.5rem 0 0;padding:0;display:flex;flex-direction:column;gap:.5rem">
            @foreach ($changes as $change)
                <li style="padding-inline-start:.75rem;border-inline-start:2px solid rgba(127,127,127,.3)">
                    <bdi dir="ltr" style="font-weight:600">{{ $change['version'] }}</bdi>
                    @if ($change['date'])<time datetime="{{ $change['date'] }}" style="opacity:.6;margin-inline-start:.5rem">{{ $change['date'] }}</time>@endif
                    @if ($change['text'] !== '')
                        <p style="margin:.2rem 0 0;opacity:.8;white-space:pre-line">{{ $change['text'] }}</p>
                    @endif
                </li>
            @endforeach
        </ol>
    </details>
@endif
