<x-filament-panels::page>
    <style>
        .qs-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(20rem, 1fr)); }
        .qs-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .qs-table th, .qs-table td { padding: .4rem .25rem; text-align: start; border-bottom: 1px solid rgba(127,127,127,.15); }
        .qs-table th { font-weight: 500; opacity: .8; width: 45%; }
        .qs-report { width: 100%; min-height: 14rem; font-family: ui-monospace, monospace; font-size: .8rem; padding: .75rem; border-radius: .5rem; border: 1px solid rgba(127,127,127,.3); background: transparent; color: inherit; }
        .qs-warn { padding: .75rem 1rem; border-radius: .5rem; background: rgba(234,179,8,.15); border: 1px solid rgba(234,179,8,.4); font-size: .875rem; }
    </style>

    @php
        $badge = fn (bool $ok, string $yes, string $no) => [$ok ? 'success' : 'danger', __($ok ? $yes : $no)];
        $last = $info['scheduler']['last'];
    @endphp

    @unless ($info['scheduler']['healthy'])
        <div class="qs-warn" role="alert">
            {{ __('tools.system.scheduler_warning', ['minutes' => \App\Core\System\SchedulerHeartbeat::WARN_AFTER]) }}
            <code dir="ltr" style="display:block;margin-top:.5rem;word-break:break-all">{{ $cron }}</code>
        </div>
    @endunless

    @if (! $info['proc_open'] && in_array($info['mailer'], ['mail', 'sendmail'], true))
        <div class="qs-warn" role="alert">{{ __('settings.mail.sendmail_unavailable') }}</div>
    @endif

    @if ($info['debug'] && $info['environment'] === 'production')
        <div class="qs-warn" role="alert">{{ __('tools.system.debug_on') }}</div>
    @endif

    <div class="qs-grid">
        <x-filament::section>
            <x-slot name="heading">{{ __('tools.system.software') }}</x-slot>
            <table class="qs-table">
                <tr><th>{{ __('tools.system.qalam') }}</th><td dir="ltr" style="text-align:start">{{ $info['qalam'] }}</td></tr>
                <tr>
                    <th>{{ __('tools.system.php') }}</th>
                    <td dir="ltr" style="text-align:start">
                        {{ $info['php'] }} ({{ $info['sapi'] }})
                        @unless ($info['php_ok']) <x-filament::badge color="danger">&ge; {{ $info['php_required'] }}</x-filament::badge> @endunless
                    </td>
                </tr>
                <tr><th>{{ __('tools.system.database') }}</th><td dir="ltr" style="text-align:start">{{ $info['database'] }}</td></tr>
                <tr>
                    <th>{{ __('tools.system.proc_open') }}</th>
                    <td><x-filament::badge :color="$info['proc_open'] ? 'success' : 'warning'">{{ __($info['proc_open'] ? 'tools.system.available' : 'tools.system.disabled') }}</x-filament::badge></td>
                </tr>
                <tr><th>{{ __('tools.system.theme') }}</th><td>{{ $info['theme'] ? $info['theme']['name'].' ('.$info['theme']['version'].')' : '-' }}</td></tr>
                <tr><th>{{ __('tools.system.environment') }}</th><td dir="ltr" style="text-align:start">{{ $info['environment'] }} · {{ $info['os'] }}</td></tr>
                <tr><th>{{ __('tools.system.limits') }}</th><td dir="ltr" style="text-align:start">memory {{ $info['memory_limit'] }} · time {{ $info['max_execution_time'] }}s · upload {{ $info['upload_max_filesize'] }}</td></tr>
            </table>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">{{ __('tools.system.scheduler') }} · {{ __('tools.system.queue') }} · {{ __('tools.system.disk') }}</x-slot>
            <table class="qs-table">
                <tr>
                    <th>{{ __('tools.system.last_run') }}</th>
                    <td>
                        <x-filament::badge :color="$info['scheduler']['healthy'] ? 'success' : 'danger'">
                            {{ $last ? $last->locale(app()->getLocale())->diffForHumans() : __('tools.system.never') }}
                        </x-filament::badge>
                    </td>
                </tr>
                <tr><th>{{ __('tools.system.driver') }}</th><td dir="ltr" style="text-align:start">{{ $info['queue']['driver'] }}</td></tr>
                <tr><th>{{ __('tools.system.pending') }}</th><td dir="ltr" style="text-align:start">{{ $info['queue']['pending'] ?? '-' }}</td></tr>
                <tr><th>{{ __('tools.system.failed_jobs') }}</th><td dir="ltr" style="text-align:start">{{ $info['queue']['failed'] ?? '-' }}</td></tr>
                <tr><th>{{ __('tools.system.cache_store') }}</th><td dir="ltr" style="text-align:start">{{ $info['cache_store'] }}</td></tr>
                <tr><th>{{ __('tools.system.free') }}</th><td dir="ltr" style="text-align:start">{{ $bytes($info['disk']['free']) }} / {{ $bytes($info['disk']['total']) }}</td></tr>
                <tr><th>{{ __('tools.system.uploads') }}</th><td dir="ltr" style="text-align:start">{{ $bytes($info['disk']['uploads']) }}{{ $info['disk']['uploads_capped'] ? '+' : '' }}</td></tr>
            </table>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">{{ __('tools.system.extensions') }}</x-slot>
            <table class="qs-table">
                @foreach ($info['extensions'] as $item)
                    @php([$color, $text] = $badge((bool) $item['ok'], 'tools.system.ok', 'tools.system.missing'))
                    <tr><th dir="ltr" style="text-align:start">{{ $item['label'] }}</th><td><x-filament::badge :color="$color">{{ $text }}</x-filament::badge> @if (! empty($item['current'])) <span dir="ltr">{{ $item['current'] }}</span> @endif</td></tr>
                @endforeach
            </table>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">{{ __('tools.system.optional') }}</x-slot>
            <table class="qs-table">
                @foreach ($info['optional'] as $item)
                    <tr><th dir="ltr" style="text-align:start">{{ $item['label'] }}</th><td><x-filament::badge :color="$item['ok'] ? 'success' : 'gray'">{{ __($item['ok'] ? 'tools.system.yes' : 'tools.system.no') }}</x-filament::badge></td></tr>
                @endforeach
            </table>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">{{ __('tools.system.writable') }}</x-slot>
            <table class="qs-table">
                @foreach ($info['writable'] as $item)
                    @php([$color, $text] = $badge((bool) $item['ok'], 'tools.system.is_writable', 'tools.system.not_writable'))
                    <tr><th dir="ltr" style="text-align:start">{{ $item['label'] }}</th><td><x-filament::badge :color="$color">{{ $text }}</x-filament::badge></td></tr>
                @endforeach
            </table>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">{{ __('tools.system.plugins') }}</x-slot>
            @if ($info['plugins'] === [])
                <p style="opacity:.75">{{ __('tools.system.no_plugins') }}</p>
            @else
                <table class="qs-table">
                    @foreach ($info['plugins'] as $plugin)
                        <tr>
                            <th>{{ $plugin['name'] }}</th>
                            <td dir="ltr" style="text-align:start">{{ $plugin['version'] }}</td>
                            <td><x-filament::badge :color="$plugin['status'] === 'active' ? 'success' : 'gray'">{{ \Illuminate\Support\Facades\Lang::has('plugins.status.'.$plugin['status']) ? __('plugins.status.'.$plugin['status']) : $plugin['status'] }}</x-filament::badge></td>
                        </tr>
                    @endforeach
                </table>
            @endif
        </x-filament::section>
    </div>

    <x-filament::section>
        <x-slot name="heading">{{ __('tools.hook_debug.title') }}</x-slot>
        <p style="margin:0 0 .75rem;font-size:.875rem">{{ __('tools.hook_debug.help') }}</p>
        @if ($hookDebugForced)
            <x-filament::badge color="warning">{{ __('tools.hook_debug.forced') }}</x-filament::badge>
        @else
            <x-filament::button :color="$hookDebug ? 'danger' : 'gray'" icon="heroicon-o-bug-ant" wire:click="toggleHookDebug">{{ __($hookDebug ? 'tools.hook_debug.turn_off' : 'tools.hook_debug.turn_on') }}</x-filament::button>
        @endif
    </x-filament::section>

    <x-filament::section
        x-data="{ copied: false, copy() {
            const el = this.$refs.report;
            const done = () => { this.copied = true; setTimeout(() => this.copied = false, 2000); };
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(el.value).then(done); return; }
            el.select(); document.execCommand('copy'); done();
        } }"
    >
        <x-slot name="heading">{{ __('tools.system.report') }}</x-slot>
        <div style="display:flex;gap:.75rem;align-items:center;margin-bottom:.75rem">
            <x-filament::button icon="heroicon-o-clipboard-document" x-on:click="copy()">{{ __('tools.system.copy') }}</x-filament::button>
            <span x-show="copied" x-cloak style="font-size:.875rem">{{ __('tools.system.copied') }}</span>
        </div>
        <textarea x-ref="report" class="qs-report" dir="ltr" readonly>{{ $report }}</textarea>
    </x-filament::section>
</x-filament-panels::page>
