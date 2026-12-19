@if ($exportText !== '')
    <x-filament::modal id="sp-export" :visible="true" width="5xl" :close-by-clicking-away="false" :close-button="true" x-on:close-modal.window="$wire.closeExport()" x-on:modal-closed.window="$wire.closeExport()">
        <x-slot name="heading">Salin untuk Sintesys</x-slot>

        <div
            x-data="{
                copied: false,
                failed: false,
                async copy() {
                    this.failed = false
                    try {
                        await navigator.clipboard.writeText(this.$refs.text.value)
                        this.copied = true
                        setTimeout(() => (this.copied = false), 2500)
                    } catch (e) {
                        this.selectAll()
                        this.failed = true
                    }
                },
                selectAll() {
                    this.$refs.text.focus()
                    this.$refs.text.select()
                },
            }"
            class="space-y-3"
        >
            <textarea
                x-ref="text"
                readonly
                rows="16"
                wrap="off"
                aria-label="Teks rencana jadwal untuk Sintesys"
                class="block w-full rounded-lg border border-gray-300 bg-white p-3 font-mono text-xs dark:border-white/10 dark:bg-white/5"
                style="white-space: pre; overflow: auto;"
            >{{ $exportText }}</textarea>

            <p x-show="failed" x-cloak class="text-sm text-danger-600" role="alert">
                Penyalinan otomatis tidak tersedia. Teks sudah dipilih; tekan Ctrl+C untuk menyalin.
            </p>

            <div class="flex flex-wrap items-center gap-2">
                <x-filament::button type="button" icon="heroicon-m-clipboard-document" x-on:click="copy()">
                    <span x-show="!copied">Salin</span>
                    <span x-show="copied" x-cloak>Tersalin</span>
                </x-filament::button>
                <x-filament::button type="button" color="gray" x-on:click="selectAll()">Pilih semua</x-filament::button>
                <x-filament::button type="button" color="gray" wire:click="closeExport">Tutup</x-filament::button>
            </div>
        </div>
    </x-filament::modal>
@endif
