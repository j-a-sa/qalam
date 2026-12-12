<x-filament-panels::page>
    <form wire:submit="save" style="display:flex;flex-direction:column;gap:1.5rem">
        {{ $this->form }}

        <div style="display:flex;gap:.75rem">
            <x-filament::button type="submit">{{ __('settings.save') }}</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="\App\Filament\Pages\Plugins\ManagePlugins::getUrl()">{{ __('plugins.back') }}</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
