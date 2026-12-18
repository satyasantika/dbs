<x-filament-panels::page>
    <form wire:submit="register" class="space-y-6">
        {{ $this->form }}

        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="register">
            <span wire:loading.remove wire:target="register">Kirim pendaftaran</span>
            <span wire:loading wire:target="register">Mengunggah berkas ke Drive…</span>
        </x-filament::button>
    </form>
</x-filament-panels::page>
