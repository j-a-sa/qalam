@php($rows = $getRows())
@php($colors = ['sent' => 'success', 'failed' => 'danger', 'skipped' => 'gray', 'pending' => 'warning', 'sending' => 'info'])
@if ($rows !== [])
    <div style="display:grid;gap:.5rem">
        @foreach ($rows as $row)
            <div style="display:grid;gap:.15rem;padding:.4rem 0;border-top:1px solid rgba(127,127,127,.15)">
                <div style="display:flex;gap:.5rem;align-items:center;justify-content:space-between;flex-wrap:wrap">
                    <strong style="font-size:.9rem">{{ $row['network'] }}</strong>
                    <x-filament::badge :color="$colors[$row['status']] ?? 'gray'">{{ __('qalam-social-share::auto.status.'.$row['status']) }}</x-filament::badge>
                </div>
                @if ($row['url'])
                    <a href="{{ $row['url'] }}" target="_blank" rel="noopener noreferrer nofollow" style="font-size:.8rem;text-decoration:underline">{{ __('qalam-social-share::auto.panel.view') }}</a>
                @endif
                @if ($row['error'])
                    <div style="font-size:.8rem;opacity:.8;word-break:break-word">{{ $row['error'] }}</div>
                @endif
                @if ($row['at'])
                    <div style="font-size:.75rem;opacity:.6">{{ $row['at'] }}</div>
                @endif
            </div>
        @endforeach
    </div>
@endif
