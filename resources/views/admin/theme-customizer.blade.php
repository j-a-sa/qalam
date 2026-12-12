<x-filament-panels::page>
    <style>
        .qalam-customizer { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.5rem; align-items: start; }
        @media (min-width: 1024px) { .qalam-customizer { grid-template-columns: minmax(0, 380px) minmax(0, 1fr); } }
    </style>
    <div class="qalam-customizer">
        <form wire:submit="save" style="display:flex;flex-direction:column;gap:1.25rem">
            {{ $this->form }}

            <div style="display:flex;gap:.75rem;flex-wrap:wrap">
                <x-filament::button type="submit">{{ __('themes.save') }}</x-filament::button>
                <x-filament::button type="button" color="gray" wire:click="resetToDefaults">{{ __('themes.reset') }}</x-filament::button>
            </div>
        </form>

        <x-filament::section>
            <x-slot name="heading">{{ __('themes.preview') }}</x-slot>
            <iframe
                wire:key="preview-{{ md5(json_encode($this->data)) }}"
                src="{{ $this->previewUrl() }}"
                title="{{ __('themes.preview') }}"
                style="width:100%;height:72vh;border:1px solid rgba(0,0,0,.08);border-radius:.75rem;background:#fff"
                loading="lazy"
            ></iframe>
        </x-filament::section>
    </div>
</x-filament-panels::page>
