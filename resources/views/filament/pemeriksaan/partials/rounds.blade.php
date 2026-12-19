@php $labels = $this->labels(); @endphp
<x-filament::section heading="Ronde pengajuan">
    <div class="space-y-4">
        @foreach ($this->rounds() as $round)
            <div class="rounded-lg border border-gray-200 p-3 dark:border-white/10" wire:key="ronde-{{ $round->id }}">
                <div class="mb-2 flex flex-wrap items-center gap-2">
                    <span class="font-medium">Ronde {{ $round->round }}</span>
                    @if ($round->decision === 'revision')
                        <x-filament::badge color="warning">Perlu revisi</x-filament::badge>
                    @elseif ($round->decision === 'met')
                        <x-filament::badge color="success">Memenuhi</x-filament::badge>
                    @else
                        <x-filament::badge color="gray">Terbuka</x-filament::badge>
                    @endif
                    <span class="text-xs text-gray-500">{{ $round->created_at?->format('d M Y H:i') }}</span>
                </div>

                @if (! empty($round->revision_items))
                    <div class="mb-3 rounded-lg bg-warning-50 p-2 text-sm dark:bg-warning-500/10">
                        <div class="font-medium">Catatan revisi</div>
                        <ul class="list-disc pl-5">
                            @foreach ($round->revision_items as $code => $note)
                                <li><span class="font-medium">{{ $labels[$code] ?? $code }}:</span> {{ $note }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="divide-y divide-gray-100 dark:divide-white/5">
                    @forelse (($round->files ?? []) as $code => $entry)
                        <div class="flex flex-col gap-2 py-2 sm:flex-row sm:items-center sm:justify-between">
                            <span class="text-sm">{{ $labels[$code] ?? $code }}</span>
                            @include('filament.pemeriksaan.partials.file-buttons', ['round' => $round->id, 'code' => $code, 'entry' => $entry])
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Tidak ada berkas.</p>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>
</x-filament::section>
