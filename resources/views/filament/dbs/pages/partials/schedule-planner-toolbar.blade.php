<div class="sp-toolbar">
    <div class="sp-field">
        <label for="sp-date" class="sp-field-label">Tanggal ujian</label>
        <div class="sp-toolbar-date">
            <x-filament::button color="gray" size="sm" icon="heroicon-m-chevron-left" wire:click="shiftDate(-1)" aria-label="Hari sebelumnya" />
            <x-filament::input.wrapper>
                <x-filament::input id="sp-date" type="date" wire:model.live="date" />
            </x-filament::input.wrapper>
            <x-filament::button color="gray" size="sm" icon="heroicon-m-chevron-right" wire:click="shiftDate(1)" aria-label="Hari berikutnya" />
            <x-filament::button color="gray" size="sm" wire:click="goToToday">Hari ini</x-filament::button>
        </div>
    </div>

    <div class="sp-field">
        <span class="sp-field-label">{{ $dateLabel }}</span>
        <x-filament::button
            icon="heroicon-m-arrow-path"
            wire:click="refreshFromSintesys"
            wire:loading.attr="disabled"
            wire:target="refreshFromSintesys"
        >
            <span wire:loading.remove wire:target="refreshFromSintesys">Segarkan dari Sintesys</span>
            <span wire:loading wire:target="refreshFromSintesys">Menarik data Sintesys…</span>
        </x-filament::button>
        <x-filament::button color="gray" icon="heroicon-m-clipboard-document" wire:click="openExport">
            Salin untuk Sintesys
        </x-filament::button>
        <x-filament::button color="gray" icon="heroicon-m-chat-bubble-left-right" wire:click="openLecturerAnnouncement">
            Salin pesan grup dosen
        </x-filament::button>
    </div>
</div>

<div class="sp-freshness" data-state="{{ $freshness['state'] }}" role="status">
    <x-filament::icon
        :icon="$freshness['state'] === 'fresh' ? 'heroicon-m-check-circle' : 'heroicon-m-exclamation-triangle'"
        class="h-5 w-5"
    />
    <span>{{ $freshness['text'] }}</span>
</div>
