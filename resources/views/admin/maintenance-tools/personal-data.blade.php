<x-filament-panels::page>
    <style>
        .qp-row { display: flex; flex-wrap: wrap; gap: .5rem; align-items: flex-end; }
        .qp-field { display: flex; flex-direction: column; gap: .25rem; flex: 1 1 18rem; }
        .qp-muted { opacity: .75; font-size: .875rem; margin: 0 0 .75rem; }
        .qp-error { color: var(--danger-600, #dc2626); font-size: .875rem; }
        .qp-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .qp-table th, .qp-table td { padding: .5rem .25rem; text-align: start; border-bottom: 1px solid rgba(127,127,127,.15); vertical-align: top; }
    </style>

    <x-filament::section>
        <x-slot name="heading">{{ __('privacy.heading') }}</x-slot>
        <p class="qp-muted">{{ __('privacy.description') }}</p>
        <div class="qp-row">
            <label class="qp-field">
                <span>{{ __('privacy.email') }}</span>
                <x-filament::input.wrapper :valid="! $errors->has('email')">
                    <x-filament::input type="email" dir="ltr" wire:model.live.debounce.500ms="email" wire:keydown.enter="search" placeholder="name@example.com" />
                </x-filament::input.wrapper>
            </label>
            <x-filament::button wire:click="search" color="gray">{{ __('privacy.search') }}</x-filament::button>
            <x-filament::button wire:click="download" icon="heroicon-o-arrow-down-tray">{{ __('privacy.export') }}</x-filament::button>
            <x-filament::button wire:click="erase" wire:confirm="{{ __('privacy.confirm') }}" color="danger" icon="heroicon-o-trash">{{ __('privacy.erase') }}</x-filament::button>
        </div>
        @error('email')<p class="qp-error">{{ $message }}</p>@enderror
    </x-filament::section>

    @if ($found !== null)
        <x-filament::section>
            <x-slot name="heading">{{ __('privacy.found') }}</x-slot>
            @if ($found === [])
                <p class="qp-muted">{{ __('privacy.nothing') }}</p>
            @else
                <table class="qp-table">
                    <tr><th>{{ __('privacy.source') }}</th><th>{{ __('privacy.records') }}</th></tr>
                    @foreach ($found as $key => $row)
                        <tr wire:key="found-{{ $key }}"><td>{{ $row['label'] }}</td><td dir="ltr" style="text-align:end">{{ number_format($row['count']) }}</td></tr>
                    @endforeach
                </table>
            @endif
        </x-filament::section>
    @endif

    @if ($erased !== null)
        <x-filament::section>
            <x-slot name="heading">{{ __('privacy.result') }}</x-slot>
            @if ($erased === [])
                <p class="qp-muted">{{ __('privacy.nothing') }}</p>
            @else
                <table class="qp-table">
                    <tr><th>{{ __('privacy.source') }}</th><th>{{ __('privacy.erased_col') }}</th><th>{{ __('privacy.kept_col') }}</th><th></th></tr>
                    @foreach ($erased as $key => $row)
                        <tr wire:key="erased-{{ $key }}"><td>{{ $row['label'] }}</td><td dir="ltr" style="text-align:end">{{ number_format($row['erased']) }}</td><td dir="ltr" style="text-align:end">{{ number_format($row['kept']) }}</td><td class="qp-muted">{{ $row['reason'] }}</td></tr>
                    @endforeach
                </table>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
