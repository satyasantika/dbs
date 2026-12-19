<x-filament-panels::page>
    <div class="flex gap-2">
        <x-filament::button :color="$this->tab === 'menunggu' ? 'primary' : 'gray'" wire:click="setTab('menunggu')" size="sm">
            Menunggu surat
        </x-filament::button>
        <x-filament::button :color="$this->tab === 'terbit' ? 'primary' : 'gray'" wire:click="setTab('terbit')" size="sm">
            Sudah terbit
        </x-filament::button>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
