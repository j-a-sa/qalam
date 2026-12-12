<x-filament-panels::page>
    @if ($preloading)
        <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="warning" :heading="__('updates.docker_preload.heading')">
            {{ __('updates.docker_preload.body') }}
        </x-filament::section>
    @endif
    @if ($pendingUpdate)
        <x-filament::section>
            @if ($pendingUpdate['running'])
                <div wire:poll.10s>{{ __('updates.in_progress') }}</div>
            @else
                <div wire:init="finishUpdate" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
                    <span>{{ $pendingUpdate['phase'] === \App\Updater\Updater::PHASE_SWAPPED ? __('updates.finishing', ['version' => $pendingUpdate['version']]) : __('updates.interrupted', ['version' => $pendingUpdate['version']]) }}</span>
                    <x-filament::button color="warning" wire:click="finishUpdate">{{ __('updates.finish') }}</x-filament::button>
                </div>
            @endif
        </x-filament::section>
    @endif

    @if ($pending > 0 && ! $pendingUpdate)
        <x-filament::section>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
                <span>{{ __('updates.pending_migrations', ['count' => $pending]) }}</span>
                <x-filament::button color="warning" wire:click="migrateNow">{{ __('updates.migrate') }}</x-filament::button>
            </div>
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">{{ __('updates.current', ['version' => $current]) }}</x-slot>

        @if ($pendingUpdate)
            {{-- The pending update section above says what is going on. --}}
        @elseif ($available)
            <p style="margin-top:0"><strong>{{ __('updates.available', ['version' => is_scalar($available['version'] ?? null) ? (string) $available['version'] : '']) }}</strong></p>
            @php($notes = is_array($available['changelog'] ?? null) ? ($available['changelog'][$locale] ?? $available['changelog']['en'] ?? '') : ($available['changelog'] ?? ''))
            @php($notes = is_scalar($notes) ? (string) $notes : '')
            @if ($notes)
                <div style="white-space:pre-line;opacity:.8;margin-bottom:1rem">{{ $notes }}</div>
            @endif
            @if ($compatibility !== [])
                <div role="note" style="padding:.75rem 1rem;border-radius:.75rem;background:rgba(217,119,6,.1);color:rgb(146,64,14);margin-bottom:1rem">
                    <strong>{{ __('updates.compat_title') }}</strong>
                    <ul style="margin:.4rem 0 0;padding-inline-start:1.2rem">
                        @foreach ($compatibility as $issue)
                            <li>{{ __('updates.compat_'.$issue['reason'], ['name' => $issue['name'], 'version' => $issue['detail']]) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <p style="font-size:.85rem;opacity:.7">{{ __('updates.backup_note') }}</p>
            {{ $this->updateNowAction }}
        @else
            <p style="margin-top:0">{{ __('updates.up_to_date') }}</p>
        @endif

            <div style="margin-top:1rem">
                <x-filament::button color="gray" wire:click="checkNow">{{ __('updates.check') }}</x-filament::button>
            </div>
            <label style="display:flex;gap:.6rem;align-items:flex-start;margin-top:1rem;cursor:pointer">
                <x-filament::input.checkbox wire:model.live="autoSecurity" />
                <span>
                    <strong>{{ __('updates.auto_security') }}</strong>
                    <span style="display:block;font-size:.85rem;opacity:.7">{{ __('updates.auto_security_help') }}</span>
                </span>
            </label>
            <form wire:submit="saveWindow" style="margin-top:1rem;padding-top:1rem;border-top:1px solid rgba(0,0,0,.06)">
                <label style="display:flex;gap:.6rem;align-items:flex-start;cursor:pointer">
                    <x-filament::input.checkbox wire:model.live="windowEnabled" />
                    <span>
                        <strong>{{ __('updates.window.title') }}</strong>
                        <span style="display:block;font-size:.85rem;opacity:.7">{{ __('updates.window.help', ['zone' => app(\App\Updater\UpdateWindow::class)->timezone()]) }}</span>
                    </span>
                </label>
                @if ($windowEnabled)
                    <div style="display:flex;gap:1rem;flex-wrap:wrap;margin-top:.75rem;align-items:flex-end">
                        <label style="display:block">
                            <span style="display:block;font-size:.85rem;margin-bottom:.25rem">{{ __('updates.window.from') }}</span>
                            <x-filament::input.wrapper><x-filament::input type="time" wire:model="windowStart" dir="ltr" /></x-filament::input.wrapper>
                        </label>
                        <label style="display:block">
                            <span style="display:block;font-size:.85rem;margin-bottom:.25rem">{{ __('updates.window.to') }}</span>
                            <x-filament::input.wrapper><x-filament::input type="time" wire:model="windowEnd" dir="ltr" /></x-filament::input.wrapper>
                        </label>
                    </div>
                    <div style="display:flex;gap:.9rem;flex-wrap:wrap;margin-top:.75rem">
                        @foreach ($this->weekdays() as $day => $name)
                            <label style="display:flex;gap:.35rem;align-items:center;cursor:pointer">
                                <x-filament::input.checkbox wire:model="windowDays" value="{{ $day }}" />
                                <span style="font-size:.9rem">{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('windowEnd')<p style="color:#dc2626;font-size:.85rem;margin:.5rem 0 0">{{ $message }}</p>@enderror
                    @error('windowDays')<p style="color:#dc2626;font-size:.85rem;margin:.5rem 0 0">{{ $message }}</p>@enderror
                @endif
                <div style="margin-top:.75rem">
                    <x-filament::button type="submit" size="sm">{{ __('updates.window.save') }}</x-filament::button>
                </div>
            </form>
    </x-filament::section>

    @if ($history->isNotEmpty())
        <x-filament::section>
            <x-slot name="heading">{{ __('updates.history') }}</x-slot>
            <table style="width:100%;font-size:.9rem;border-collapse:collapse">
                @foreach ($history as $item)
                    <tr style="border-bottom:1px solid rgba(0,0,0,.06)">
                        <td style="padding:.5rem 0" dir="ltr">{{ $item->from_version }} → {{ $item->to_version }}</td>
                        <td><x-filament::badge :color="match ($item->status) { 'succeeded' => 'success', 'started' => 'gray', default => 'danger' }">{{ __('updates.status.'.$item->status) }}</x-filament::badge></td>
                        <td>{{ $item->user?->name }}</td>
                        <td>{{ qalam_admin_date($item->created_at) }}</td>
                    </tr>
                @endforeach
            </table>
        </x-filament::section>
    @endif
</x-filament-panels::page>
