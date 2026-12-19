<x-filament-panels::page>
    <div class="flex gap-2">
        <x-filament::button :color="$this->tab === 'belum' ? 'primary' : 'gray'" wire:click="setTab('belum')" size="sm">
            Belum ditugaskan
        </x-filament::button>
        <x-filament::button :color="$this->tab === 'berjalan' ? 'primary' : 'gray'" wire:click="setTab('berjalan')" size="sm">
            Sedang berjalan
        </x-filament::button>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
