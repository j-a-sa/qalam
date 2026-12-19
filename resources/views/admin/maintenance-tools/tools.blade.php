<x-filament-panels::page>
    <style>
        .qt-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr)); }
        .qt-row { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
        .qt-muted { opacity: .75; font-size: .875rem; margin: 0 0 .75rem; }
        .qt-bar { height: .5rem; border-radius: 999px; background: rgba(127,127,127,.2); overflow: hidden; }
        .qt-bar > span { display: block; height: 100%; background: var(--primary-500, #3b82f6); transition: width .3s; }
        .qt-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .qt-table th, .qt-table td { padding: .5rem .25rem; text-align: start; border-bottom: 1px solid rgba(127,127,127,.15); vertical-align: top; }
        .qt-field { display: flex; flex-direction: column; gap: .25rem; flex: 1 1 16rem; }
        .qt-field input { width: 100%; }
    </style>

    @if ($active->isNotEmpty())
        <div wire:poll.1500ms="tick">
            <x-filament::section>
                <x-slot name="heading">{{ __('tools.running') }}</x-slot>
                @foreach ($active as $run)
                    @php($percent = $run->percent())
                    <div style="margin-bottom:.75rem" wire:key="active-{{ $run->id }}">
                        <div class="qt-row" style="justify-content:space-between">
                            <strong>{{ __('tools.names.'.$run->tool) }}@if (($run->params['dry_run'] ?? false)) ({{ __('tools.dry') }})@endif</strong>
                            <span class="qt-muted" style="margin:0">
                                @if ($run->total)
                                    {{ __('tools.progress', ['progress' => number_format(min($run->progress, $run->total)), 'total' => number_format($run->total)]) }} · {{ $percent }}%
                                @endif
                            </span>
                        </div>
                        <div class="qt-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent ?? 0 }}"><span style="width: {{ $percent ?? 5 }}%"></span></div>
                    </div>
                @endforeach
            </x-filament::section>
        </div>
    @endif

    <p class="qt-muted">{{ __('tools.intro') }}</p>

    <div class="qt-grid">
        <x-filament::section>
            <x-slot name="heading">{{ __('tools.cache.heading') }}</x-slot>
            <p class="qt-muted">{{ __('tools.cache.description') }}</p>
            <div class="qt-row">
                @foreach (['application', 'view', 'route', 'config'] as $target)
                    <x-filament::button size="sm" color="gray" wire:click="runTool('clear_cache', '{{ $target }}')" :disabled="in_array('clear_cache', $busy, true)">{{ __('tools.cache.'.$target) }}</x-filament::button>
                @endforeach
                <x-filament::button size="sm" wire:click="runTool('clear_cache', 'all')" :disabled="in_array('clear_cache', $busy, true)">{{ __('tools.cache.all') }}</x-filament::button>
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">{{ __('tools.market.heading') }}</x-slot>
            <p class="qt-muted">{{ __('tools.market.description') }}</p>
            <x-filament::button size="sm" wire:click="runTool('market_catalog')" :disabled="in_array('market_catalog', $busy, true)">{{ __('tools.market.button') }}</x-filament::button>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">{{ __('tools.sitemap.heading') }}</x-slot>
            <p class="qt-muted">{{ __('tools.sitemap.description') }}</p>
            <x-filament::button size="sm" wire:click="runTool('sitemap')" :disabled="in_array('sitemap', $busy, true)">{{ __('tools.sitemap.button') }}</x-filament::button>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">{{ __('tools.rerender.heading') }}</x-slot>
            <p class="qt-muted">{{ __('tools.rerender.description') }}</p>
            <x-filament::button size="sm" wire:click="runTool('rerender')" wire:confirm="{{ __('tools.rerender.confirm') }}" :disabled="in_array('rerender', $busy, true)">{{ __('tools.rerender.button') }}</x-filament::button>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">{{ __('tools.regenerate_images.heading') }}</x-slot>
            <p class="qt-muted">{{ __('tools.regenerate_images.description') }}</p>
            <x-filament::button size="sm" wire:click="runTool('regenerate_images')" wire:confirm="{{ __('tools.regenerate_images.confirm') }}" :disabled="in_array('regenerate_images', $busy, true)">{{ __('tools.regenerate_images.button') }}</x-filament::button>
        </x-filament::section>
    </div>

    <x-filament::section>
        <x-slot name="heading">{{ __('tools.replace.heading') }}</x-slot>
        <p class="qt-muted">{{ __('tools.replace.description') }}</p>
        <div class="qt-row" style="align-items:flex-end">
            <label class="qt-field">
                <span>{{ __('tools.replace.old') }}</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="url" dir="ltr" wire:model.live.debounce.500ms="oldUrl" placeholder="https://old.example.com" />
                </x-filament::input.wrapper>
            </label>
            <label class="qt-field">
                <span>{{ __('tools.replace.new') }}</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="url" dir="ltr" wire:model.live.debounce.500ms="newUrl" placeholder="https://example.com" />
                </x-filament::input.wrapper>
            </label>
        </div>
        <div class="qt-row" style="margin-top:1rem">
            <x-filament::button color="gray" wire:click="dryRunReplace" :disabled="in_array('replace_url', $busy, true)">{{ __('tools.replace.dry_run') }}</x-filament::button>
            <x-filament::button color="danger" wire:click="applyReplace" :disabled="! $dryRun || in_array('replace_url', $busy, true)"
                wire:confirm="{{ __('tools.replace.confirm', ['old' => $oldUrl, 'new' => $newUrl]) }}">{{ __('tools.replace.apply') }}</x-filament::button>
        </div>

        @if ($dryRun)
            <div style="margin-top:1rem">
                <p style="margin:0 0 .5rem"><strong>{{ __('tools.replace.dry_result', ['count' => $dryRun->affected]) }}</strong></p>
                <table class="qt-table">
                    @foreach ($areas as $area)
                        <tr>
                            <td>{{ __('tools.replace.areas.'.$area) }}</td>
                            <td dir="ltr" style="text-align:end">{{ number_format((int) ($dryRun->result['counts'][$area] ?? 0)) }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @else
            <p class="qt-muted" style="margin-top:1rem">{{ __('tools.replace.needs_dry_run') }}</p>
        @endif
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">{{ __('transfer.heading') }}</x-slot>
        <p class="qt-muted">{{ __('transfer.description') }}</p>
        <div class="qt-grid">
            <div>
                <x-filament::button wire:click="exportSite" :disabled="in_array('site_export', $busy, true)">{{ __('transfer.export.button') }}</x-filament::button>
                <p class="qt-muted" style="margin-top:.75rem">{{ __('transfer.export.kept', ['count' => \App\Core\Transfer\SiteExporter::KEEP]) }} {{ __('transfer.export.cli') }}</p>
                <strong>{{ __('transfer.export.list') }}</strong>
                @forelse ($exports as $export)
                    <div class="qt-row" style="justify-content:space-between;margin-top:.5rem" wire:key="export-{{ $export['name'] }}">
                        <span dir="ltr" style="font-size:.875rem">{{ $export['name'] }} · {{ \Illuminate\Support\Number::fileSize($export['size']) }}</span>
                        <x-filament::button size="xs" color="gray" icon="heroicon-o-arrow-down-tray" wire:click="downloadExport('{{ $export['name'] }}')">{{ __('transfer.export.download') }}</x-filament::button>
                    </div>
                @empty
                    <p class="qt-muted">{{ __('transfer.export.none') }}</p>
                @endforelse
            </div>
            <form wire:submit="importSite">
                <label class="qt-field">
                    <span>{{ __('transfer.import.file') }} <span class="qt-muted" dir="ltr">(≤ {{ \Illuminate\Support\Number::fileSize($uploadLimit) }})</span></span>
                    <input type="file" accept=".zip,application/zip" wire:model="importFile">
                </label>
                @error('importFile') <p style="color:var(--danger-600,#dc2626);font-size:.875rem">{{ $message }}</p> @enderror
                <label class="qt-row" style="margin-top:.75rem"><x-filament::input.checkbox wire:model="importUsers" /> <span>{{ __('transfer.import.users') }}</span></label>
                <label class="qt-row" style="margin-top:.5rem"><x-filament::input.checkbox wire:model="importSettings" /> <span>{{ __('transfer.import.settings') }}</span></label>
                <p class="qt-muted" style="margin-top:.75rem">{{ __('transfer.import.note') }}</p>
                <x-filament::button type="submit" color="warning" wire:confirm="{{ __('transfer.import.confirm') }}" :disabled="in_array('site_import', $busy, true)">{{ __('transfer.import.button') }}</x-filament::button>
                @if ($lastImport)
                    <table class="qt-table" style="margin-top:1rem">
                        <tr><th>{{ __('tools.names.site_import') }}</th><th>{{ __('transfer.result.created') }}</th><th>{{ __('transfer.result.existing') }}</th></tr>
                        @foreach ((array) ($lastImport->result['counts'] ?? []) as $collection => $count)
                            <tr><td>{{ __('transfer.collections.'.$collection) }}</td><td>{{ number_format((int) ($count['created'] ?? 0)) }}</td><td>{{ number_format((int) ($count['existing'] ?? 0)) }}</td></tr>
                        @endforeach
                    </table>
                @endif
            </form>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">{{ __('tools.recent') }}</x-slot>
        @if ($recent->isEmpty())
            <p class="qt-muted">{{ __('tools.none') }}</p>
        @else
            <div style="overflow-x:auto">
                <table class="qt-table">
                    <thead>
                        <tr>
                            <th>{{ __('tools.tool') }}</th>
                            <th>{{ __('tools.status_label') }}</th>
                            <th>{{ __('tools.affected') }}</th>
                            <th>{{ __('tools.details') }}</th>
                            <th>{{ __('tools.user') }}</th>
                            <th>{{ __('tools.date') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recent as $run)
                            <tr wire:key="run-{{ $run->id }}">
                                <td>
                                    {{ __('tools.names.'.$run->tool) }}
                                    @if ($run->tool === 'clear_cache')
                                        ({{ __('tools.targets.'.($run->params['target'] ?? 'all')) }})
                                    @elseif ($run->tool === 'replace_url' && ($run->params['dry_run'] ?? false))
                                        ({{ __('tools.dry') }})
                                    @endif
                                </td>
                                <td><x-filament::badge :color="match ($run->status) { 'completed' => 'success', 'running' => 'warning', default => 'danger' }">{{ __('tools.status.'.$run->status) }}</x-filament::badge></td>
                                <td dir="ltr" style="text-align:start">{{ number_format($run->affected) }}</td>
                                <td style="font-size:.8rem;opacity:.8">
                                    @if ($run->error)
                                        {{ \Illuminate\Support\Str::limit($run->error, 160) }}
                                    @elseif ($run->tool === 'replace_url')
                                        <span dir="ltr">{{ $run->params['old'] ?? '' }} → {{ $run->params['new'] ?? '' }}</span>
                                    @endif
                                </td>
                                <td>{{ $run->user?->name }}</td>
                                <td>{{ qalam_admin_date($run->created_at) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    @if ($activity->isNotEmpty())
        <x-filament::section collapsible collapsed>
            <x-slot name="heading">{{ __('tools.activity') }}</x-slot>
            <table class="qt-table">
                @foreach ($activity as $entry)
                    <tr wire:key="activity-{{ $entry->id }}">
                        <td dir="ltr" style="text-align:start"><code>{{ $entry->action }}</code></td>
                        <td>{{ $entry->properties['status'] ?? '' }}</td>
                        <td>{{ $entry->user?->name }}</td>
                        <td>{{ qalam_admin_date($entry->created_at) }}</td>
                    </tr>
                @endforeach
            </table>
        </x-filament::section>
    @endif
</x-filament-panels::page>
