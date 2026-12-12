<x-filament-panels::page>
    @php($report = $this->report())
    @php($t = fn (string $key, array $r = []) => __('qalam-cookie-consent::messages.'.$key, $r))
    @php($colors = ['necessary' => 'gray', 'analytics' => 'info', 'marketing' => 'warning', 'unclassified' => 'danger'])
    <style>
        .qcs-table{width:100%;border-collapse:collapse;font-size:.875rem}
        .qcs-table th,.qcs-table td{padding:.55rem .5rem;border-bottom:1px solid rgba(127,127,127,.15);text-align:start;vertical-align:top}
        .qcs-table th{font-weight:600;opacity:.75}
        .qcs-wrap{overflow-x:auto}
        .qcs-badges{display:flex;gap:.25rem;flex-wrap:wrap}
    </style>

    <x-filament::section>
        <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap">
            @if ($report['scanned_at'])
                <span>{{ $t('last_scan', ['date' => $report['scanned_at'], 'pages' => count($report['result']['pages'] ?? [])]) }}</span>
            @else
                <span style="opacity:.75">{{ $t('never_scanned') }}</span>
            @endif
        </div>
        <p style="margin-top:.5rem;font-size:.85rem;opacity:.75">{{ $t('scan_help') }}</p>
    </x-filament::section>

    @if ($report['warnings'] !== [])
        <x-filament::section :heading="$t('warnings')">
            <ul style="display:grid;gap:.4rem;list-style:disc;padding-inline-start:1.25rem">
                @foreach ($report['warnings'] as $warning)
                    <li style="color:var(--danger-600,#dc2626)">{{ $warning }}</li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif

    <x-filament::section :heading="$t('cookies_heading')" :description="$t('cookies_help')">
        <div class="qcs-wrap">
            <table class="qcs-table">
                <thead><tr><th>{{ $t('col_name') }}</th><th>{{ $t('col_provider') }}</th><th>{{ $t('col_category') }}</th><th>{{ $t('col_purpose') }}</th><th>{{ $t('col_duration') }}</th><th>{{ $t('col_source') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($report['rows'] as $row)
                        <tr>
                            <td dir="ltr" style="font-family:monospace">{{ $row['name'] }}</td>
                            <td>{{ $row['provider'] }}</td>
                            <td><x-filament::badge :color="$colors[$row['category']] ?? 'gray'">{{ $t($row['category']) }}</x-filament::badge></td>
                            <td>{{ \QalamCookieConsent\Store::text($row['purpose']) }}</td>
                            <td>{{ \QalamCookieConsent\Store::text($row['duration']) }}</td>
                            <td><div class="qcs-badges">@foreach ($row['sources'] as $source)<x-filament::badge color="gray" size="sm">{{ $t('source_'.$source) }}</x-filament::badge>@endforeach</div></td>
                            <td style="white-space:nowrap">
                                {{ ($this->classifyAction)(['name' => $row['name']]) }}
                                @if ($row['overridden'] || in_array('browser', $row['sources'], true))
                                    {{ ($this->forgetAction)(['name' => $row['name']]) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section :heading="$t('trackers_heading')">
        @if ($report['trackers'] === [])
            <p style="opacity:.7">{{ $t('no_trackers') }}</p>
        @else
            <div class="qcs-wrap">
                <table class="qcs-table">
                    <thead><tr><th>{{ $t('col_provider') }}</th><th>{{ $t('col_category') }}</th><th>{{ $t('col_status') }}</th><th>{{ $t('col_pages') }}</th><th>{{ $t('col_example') }}</th></tr></thead>
                    <tbody>
                        @foreach ($report['trackers'] as $tracker)
                            <tr>
                                <td>{{ $tracker['provider'] }}</td>
                                <td><x-filament::badge :color="$colors[$tracker['category']] ?? 'gray'">{{ $t($tracker['category']) }}</x-filament::badge></td>
                                <td>
                                    @if ($tracker['category'] === 'necessary')
                                        <x-filament::badge color="gray">{{ $t('status_necessary') }}</x-filament::badge>
                                    @elseif ($tracker['ungated'] > 0)
                                        <x-filament::badge color="danger">{{ $t('status_before') }}</x-filament::badge>
                                    @else
                                        <x-filament::badge color="success">{{ $t('status_gated') }}</x-filament::badge>
                                    @endif
                                </td>
                                <td>{{ $tracker['page_count'] }}</td>
                                <td dir="ltr" style="font-family:monospace;font-size:.75rem;word-break:break-all">{{ \Illuminate\Support\Str::limit($tracker['src'], 90) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    <x-filament::section :heading="$t('policy_heading')">
        <p style="font-size:.9rem">{{ $t('policy_help') }} <code dir="ltr">{{ \QalamCookieConsent\CookieList::PLACEHOLDER }}</code></p>
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-panels::page>
