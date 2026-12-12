<x-filament-panels::page>
    <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:end">
        <label style="display:grid;gap:.25rem">
            <span style="font-size:.85rem;font-weight:600">{{ __('tools.translations.language') }}</span>
            <select wire:model.live="locale" style="padding:.5rem .7rem;border:1px solid rgba(0,0,0,.2);border-radius:.5rem;background:transparent">
                @foreach ($locales as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach
            </select>
        </label>
        <label style="display:grid;gap:.25rem;flex:1;min-width:220px">
            <span style="font-size:.85rem;font-weight:600">{{ __('tools.translations.search') }}</span>
            <input type="search" wire:model.live.debounce.400ms="search" placeholder="{{ __('tools.translations.search_placeholder') }}" style="padding:.5rem .7rem;border:1px solid rgba(0,0,0,.2);border-radius:.5rem;background:transparent">
        </label>
        <label style="display:flex;gap:.4rem;align-items:center"><input type="checkbox" wire:model.live="changedOnly"> {{ __('tools.translations.changed_only', ['count' => $count]) }}</label>
    </div>
    <p style="font-size:.85rem;opacity:.75">{{ __('tools.translations.help') }}</p>

    @if ($rows === [] && ($search !== '' || $changedOnly))
        <p>{{ __('tools.translations.none') }}</p>
    @endif

    <div style="display:grid;gap:.75rem">
        @foreach ($rows as $row)
            <div wire:key="t-{{ md5($row['key']) }}" style="border:1px solid rgba(0,0,0,.1);border-radius:.75rem;padding:.8rem;display:grid;gap:.4rem">
                <code dir="ltr" style="font-size:.75rem;opacity:.7">{{ $row['key'] }}</code>
                <div style="font-size:.9rem"><span style="opacity:.7">{{ __('tools.translations.original') }}:</span> {{ $row['text'] }}</div>
                <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
                    <input type="text" wire:model="edits.{{ md5($row['key']) }}" placeholder="{{ $row['text'] }}" style="flex:1;min-width:220px;padding:.45rem .6rem;border:1px solid rgba(0,0,0,.2);border-radius:.5rem;background:transparent">
                    <x-filament::button size="sm" wire:click="save(@js($row['key']))">{{ __('tools.translations.save') }}</x-filament::button>
                    @if ($row['override'] !== null)
                        <x-filament::button size="sm" color="gray" wire:click="restore(@js($row['key']))">{{ __('tools.translations.restore') }}</x-filament::button>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</x-filament-panels::page>
