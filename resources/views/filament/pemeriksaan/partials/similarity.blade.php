@php
    $canReview = $this->canReview();
    $skripsi = $this->located('skripsi');
    $lembar = $this->located('lembar_pengesahan');
@endphp
<x-filament::section heading="Similaritas per bab">
    <div class="divide-y divide-gray-200 dark:divide-white/10">
        @foreach ($this->chapterRows() as $row)
            <div class="grid grid-cols-1 gap-3 py-3 md:grid-cols-3 md:gap-4" wire:key="bab-{{ $row['k'] }}">
                <div class="space-y-2">
                    <div class="font-medium">{{ $row['label'] }} <span class="text-xs text-gray-500">(berkas mahasiswa)</span></div>
                    @if ($row['student'])
                        @include('filament.pemeriksaan.partials.file-buttons', ['round' => $row['student']['round'], 'code' => $row['student']['code'], 'entry' => $row['student']['entry']])
                    @else
                        <p class="text-sm text-gray-500">Belum ada berkas.</p>
                    @endif
                </div>

                <div class="space-y-2">
                    <div class="text-sm font-medium">Hasil Turnitin</div>
                    @if ($row['result'])
                        @include('filament.pemeriksaan.partials.file-buttons', ['round' => $row['result']['round'], 'code' => $row['result']['code'], 'entry' => $row['result']['entry']])
                    @else
                        <p class="text-sm text-gray-500">Belum diunggah.</p>
                    @endif
                    @if ($canReview)
                        <x-filament::button size="xs" icon="heroicon-m-arrow-up-tray"
                            wire:click="mountAction('uploadResult', { chapter: {{ $row['k'] }} })">
                            Unggah hasil Turnitin
                        </x-filament::button>
                    @endif
                </div>

                <div class="space-y-2">
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="font-medium">Persentase</span>
                        <span class="text-gray-500">ambang {{ $row['threshold'] }}%</span>
                        @if ($row['pass'] === true)
                            <x-filament::badge color="success">Lolos</x-filament::badge>
                        @elseif ($row['pass'] === false)
                            <x-filament::badge color="danger">Melebihi ambang</x-filament::badge>
                        @endif
                    </div>
                    @if ($canReview)
                        <div class="flex items-center gap-2">
                            <x-filament::input.wrapper class="w-28">
                                <x-filament::input type="text" inputmode="decimal" placeholder="0" wire:model="percents.{{ $row['k'] }}" />
                            </x-filament::input.wrapper>
                            <span class="text-sm">%</span>
                            <x-filament::button size="xs" color="gray" wire:click="savePercentage({{ $row['k'] }})">Simpan</x-filament::button>
                        </div>
                    @elseif ($row['value'] !== null)
                        <div class="text-sm">{{ rtrim(rtrim(number_format($row['value'], 2, ',', ''), '0'), ',') }}%</div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
        @foreach (['Skripsi lengkap' => $skripsi, 'Lembar pengesahan' => $lembar] as $label => $loc)
            <div class="space-y-2">
                <div class="text-sm font-medium">{{ $label }}</div>
                @if ($loc)
                    @include('filament.pemeriksaan.partials.file-buttons', ['round' => $loc['round'], 'code' => $loc['code'], 'entry' => $loc['entry']])
                @else
                    <p class="text-sm text-gray-500">Belum ada berkas.</p>
                @endif
            </div>
        @endforeach
    </div>
</x-filament::section>
