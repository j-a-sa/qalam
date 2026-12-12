@if ($this->unsigned)
    <div role="alert" style="display:flex;flex-direction:column;gap:.75rem;padding:1rem;border-radius:.5rem;border:1px solid rgba(217,119,6,.4);background:rgba(217,119,6,.08)">
        <strong style="color:rgb(180,83,9)">{{ __('plugins.unsigned.title') }}</strong>
        <p style="margin:0">{{ __('plugins.unsigned.'.($this->unsigned['state'] === 'unknown' ? 'unknown' : 'unsigned'), ['name' => $this->unsigned['slug'] ?? '?', 'version' => $this->unsigned['version'] ?? '?']) }}</p>
        <p style="margin:0">{{ __('plugins.unsigned.risk') }}</p>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap">
            <x-filament::button color="warning" wire:click="installUnsigned" wire:target="installUnsigned" icon="heroicon-o-shield-exclamation">{{ __('plugins.unsigned.install') }}</x-filament::button>
            <x-filament::button color="gray" wire:click="cancelUnsigned">{{ __('plugins.unsigned.cancel') }}</x-filament::button>
        </div>
    </div>
@endif
