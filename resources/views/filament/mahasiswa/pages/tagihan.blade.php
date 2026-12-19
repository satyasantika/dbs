<x-filament-panels::page>
    @foreach ([\App\Enums\ThesisCheckKind::Similarity, \App\Enums\ThesisCheckKind::Publication] as $kind)
        @php
            $card = $this->card($kind);
            $isSimilarity = $kind === \App\Enums\ThesisCheckKind::Similarity;
        @endphp

        <x-filament::section :heading="$card['title']">
            <x-slot name="headerEnd">
                <x-filament::badge :color="$card['statusColor']">{{ $card['status'] }}</x-filament::badge>
            </x-slot>

            @if ($card['mode'] === 'ineligible')
                <p class="text-sm text-gray-600 dark:text-gray-300">Tagihan muncul setelah seminar hasil.</p>
            @else
                @if ($card['mode'] === 'revision')
                    <div class="mb-4 space-y-2 text-sm">
                        <p class="font-medium">Catatan petugas, mohon unggah ulang berkas berikut:</p>
                        <ul class="list-disc space-y-1 pl-5">
                            @foreach ($card['notes'] as $code => $note)
                                <li><span class="font-medium">{{ $card['labels'][$code] ?? $code }}:</span> {{ $note }}</li>
                            @endforeach
                        </ul>
                        @if ($card['revisionUrl'])
                            <a href="{{ $card['revisionUrl'] }}" class="text-primary-600 underline" target="_blank" rel="noopener">Lihat halaman revisi</a>
                        @endif
                    </div>
                @endif

                @if ($card['mode'] === 'new' || $card['mode'] === 'revision')
                    <form wire:submit="{{ $isSimilarity ? 'submitSimilarity' : 'submitPublication' }}" class="space-y-4">
                        {{ $isSimilarity ? $this->similarityForm : $this->publicationForm }}

                        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="{{ $isSimilarity ? 'submitSimilarity' : 'submitPublication' }}">
                            <span wire:loading.remove wire:target="{{ $isSimilarity ? 'submitSimilarity' : 'submitPublication' }}">Kirim {{ $isSimilarity ? 'similaritas' : 'publikasi' }}</span>
                            <span wire:loading wire:target="{{ $isSimilarity ? 'submitSimilarity' : 'submitPublication' }}">Mengunggah berkas ke Drive…</span>
                        </x-filament::button>
                    </form>
                @else
                    <p class="text-sm text-gray-600 dark:text-gray-300" style="overflow-wrap:anywhere">
                        @if ($card['letter'])
                            Surat nomor {{ $card['letter']->full_number }} sudah terbit.
                            @if ($card['letterUrl'])
                                <a href="{{ $card['letterUrl'] }}" class="text-primary-600 underline" target="_blank" rel="noopener">Buka surat</a>
                            @endif
                        @else
                            Status: {{ $card['status'] }}.
                        @endif
                    </p>
                @endif
            @endif
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
