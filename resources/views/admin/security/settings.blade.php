<x-filament-panels::page>
    @php($t = fn (string $key, array $replace = []) => __('security.'.$key, $replace))
    <form wire:submit="save" style="display:flex;flex-direction:column;gap:1.5rem">
        {{ $this->form }}

        <div>
            <x-filament::button type="submit">{{ $t('settings.save') }}</x-filament::button>
        </div>
    </form>

    <x-filament::section :heading="$t('csp.heading')" :description="$t('csp.lead')">
        @if ($reports === [])
            <p style="margin:0;font-size:.875rem;opacity:.75">{{ $t('csp.empty') }}</p>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;font-size:.875rem;border-collapse:collapse">
                    <thead>
                        <tr style="text-align:start">
                            <th style="text-align:start;padding:.375rem .5rem">{{ $t('csp.directive') }}</th>
                            <th style="text-align:start;padding:.375rem .5rem">{{ $t('csp.blocked') }}</th>
                            <th style="text-align:start;padding:.375rem .5rem">{{ $t('csp.page') }}</th>
                            <th style="text-align:start;padding:.375rem .5rem">{{ $t('csp.count') }}</th>
                            <th style="text-align:start;padding:.375rem .5rem">{{ $t('csp.last') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reports as $report)
                            <tr style="border-top:1px solid rgba(127,127,127,.2)">
                                <td style="padding:.375rem .5rem" dir="ltr">{{ $report['directive'] }}</td>
                                <td style="padding:.375rem .5rem;word-break:break-all" dir="ltr">{{ in_array($report['blocked'], ['', 'inline', 'eval'], true) ? $t('csp.inline') : $report['blocked'] }}</td>
                                <td style="padding:.375rem .5rem;word-break:break-all" dir="ltr">{{ $report['page'] }}</td>
                                <td style="padding:.375rem .5rem">{{ $report['count'] }}</td>
                                <td style="padding:.375rem .5rem">{{ qalam_date(\Illuminate\Support\Carbon::createFromTimestamp($report['last'] ?? 0), true) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="margin-top:1rem">
                <x-filament::button size="sm" color="gray" wire:click="clearReports">{{ $t('csp.clear') }}</x-filament::button>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
