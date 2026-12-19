<x-filament-panels::page>
    <div class="space-y-6">
        @include('filament.pemeriksaan.partials.header')

        @include('filament.pemeriksaan.partials.share-revision')

        @if (! $this->verdict()['ok'] && $this->canReview())
            <div class="rounded-lg bg-gray-50 p-3 text-sm dark:bg-white/5">
                <div class="font-medium">Belum dapat dinyatakan memenuhi:</div>
                <ul class="list-disc pl-5">
                    @foreach ($this->verdict()['reasons'] as $reason)
                        <li>{{ $reason }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($this->getRecord()->kind === \App\Enums\ThesisCheckKind::Similarity)
            @include('filament.pemeriksaan.partials.similarity')
        @else
            @include('filament.pemeriksaan.partials.publication')
        @endif

        @include('filament.pemeriksaan.partials.rounds')
        @include('filament.pemeriksaan.partials.history')
    </div>
</x-filament-panels::page>
