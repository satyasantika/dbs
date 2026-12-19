<x-filament::section heading="Tugas aktif anggota">
    @forelse ($tasks as $task)
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 py-2 text-sm last:border-0">
            <div>
                <div class="font-medium">{{ $task->student?->name }} <span class="text-gray-500">({{ $task->student?->username }})</span></div>
                <div class="text-gray-600">{{ $task->kind->label() }} · {{ $task->status->label() }} · ditugaskan {{ $task->assigned_at?->format('d M Y H:i') ?? '-' }}</div>
            </div>
            <x-filament::link :href="\App\Filament\Pemeriksaan\Resources\ThesisCheckResource::getUrl('view', ['record' => $task])">Buka</x-filament::link>
        </div>
    @empty
        <p class="text-sm text-gray-500">Tidak ada tugas aktif.</p>
    @endforelse
</x-filament::section>
