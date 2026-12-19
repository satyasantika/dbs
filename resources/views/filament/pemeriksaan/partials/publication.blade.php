@php
    $meta = $this->getRecord()->latestRound()->first()?->meta ?? [];
    $fields = [
        'Nama jurnal' => $meta['journal_name'] ?? null,
        'Tautan jurnal' => $meta['journal_url'] ?? null,
        'Level Sinta' => $meta['sinta_level'] ?? null,
        'Tahun' => $meta['year'] ?? null,
        'Volume' => $meta['volume'] ?? null,
        'Nomor' => $meta['number'] ?? null,
        'Judul artikel' => $meta['article_title'] ?? null,
        'Status akreditasi' => $meta['accreditation_status'] ?? null,
        'Jenis bukti' => $meta['evidence_kind'] ?? null,
    ];
@endphp
<x-filament::section heading="Publikasi">
    @if ($this->generation() >= 2022)
        <div class="mb-4 rounded-lg bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-300">
            Mulai angkatan 2022, korespondensi wajib atas nama dosen pembimbing; nama tertera atau bertanda bintang pada LoA.
        </div>
    @endif

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        @foreach (['loa' => 'LoA atau artikel terbit', 'korespondensi' => 'Bukti korespondensi'] as $code => $label)
            @php $loc = $this->located($code); @endphp
            <div class="space-y-2">
                <div class="text-sm font-medium">{{ $label }}</div>
                @if ($loc)
                    @include('filament.pemeriksaan.partials.file-buttons', ['round' => $loc['round'], 'code' => $code, 'entry' => $loc['entry']])
                @else
                    <p class="text-sm text-gray-500">Belum ada berkas.</p>
                @endif
            </div>
        @endforeach
    </div>

    <dl class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
        @foreach ($fields as $label => $value)
            <div class="{{ $label === 'Judul artikel' ? 'sm:col-span-2' : '' }}">
                <dt class="text-gray-500">{{ $label }}</dt>
                <dd class="break-words font-medium">
                    @if ($label === 'Tautan jurnal' && is_string($value) && preg_match('#^https?://#i', $value) === 1)
                        <a href="{{ $value }}" target="_blank" rel="noopener noreferrer" class="text-primary-600 underline">{{ $value }}</a>
                    @else
                        {{ is_scalar($value) && filled($value) ? $value : '-' }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>

    <p class="mt-4 rounded-lg bg-gray-50 p-3 text-sm dark:bg-white/5">
        <span class="text-gray-500">Keterangan surat:</span>
        <span class="font-medium">{{ \App\Support\ThesisCheck\PublicationNote::from($meta) }}</span>
    </p>
</x-filament::section>
