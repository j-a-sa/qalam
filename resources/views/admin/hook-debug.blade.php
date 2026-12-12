<details id="qalam-hook-debug" dir="{{ qalam_dir() }}" style="position:fixed;inset-inline-start:.75rem;bottom:.75rem;z-index:2147483000;max-width:min(44rem,calc(100vw - 1.5rem));max-height:70vh;overflow:auto;background:#111827;color:#f9fafb;border-radius:.6rem;box-shadow:0 10px 30px rgba(0,0,0,.35);font:13px/1.5 ui-sans-serif,system-ui,sans-serif">
    <summary style="cursor:pointer;padding:.45rem .8rem;font-weight:600">{{ __('tools.hook_debug.summary', ['count' => count($report['hooks']), 'calls' => $report['calls'], 'ms' => number_format($report['ms'], 1)]) }}</summary>
    <table style="width:100%;border-collapse:collapse;font-size:12px">
        <thead>
            <tr style="text-align:start;opacity:.75">
                <th style="padding:.3rem .6rem;text-align:start">{{ __('tools.hook_debug.hook') }}</th>
                <th style="padding:.3rem .6rem;text-align:start">{{ __('tools.hook_debug.type') }}</th>
                <th style="padding:.3rem .6rem;text-align:end">{{ __('tools.hook_debug.calls') }}</th>
                <th style="padding:.3rem .6rem;text-align:end">{{ __('tools.hook_debug.listeners') }}</th>
                <th style="padding:.3rem .6rem;text-align:end">{{ __('tools.hook_debug.ms') }}</th>
                <th style="padding:.3rem .6rem;text-align:start">{{ __('tools.hook_debug.sources') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($report['hooks'] as $hook)
                <tr style="border-top:1px solid rgba(255,255,255,.08)">
                    <td style="padding:.25rem .6rem" dir="ltr"><code>{{ $hook['hook'] }}</code></td>
                    <td style="padding:.25rem .6rem">{{ __('tools.hook_debug.'.$hook['type']) }}</td>
                    <td style="padding:.25rem .6rem;text-align:end">{{ $hook['calls'] }}</td>
                    <td style="padding:.25rem .6rem;text-align:end">{{ $hook['listeners'] }}</td>
                    <td style="padding:.25rem .6rem;text-align:end">{{ number_format($hook['ms'], 2) }}</td>
                    <td style="padding:.25rem .6rem" dir="ltr">{{ collect($hook['owners'])->map(fn ($ms, $owner) => $owner.' '.number_format($ms, 2))->implode(', ') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</details>
