<x-filament::section heading="Riwayat" collapsible collapsed>
    <ul class="divide-y divide-gray-100 text-sm dark:divide-white/5">
        @forelse ($this->events() as $event)
            <li class="py-2">
                <div class="flex flex-wrap items-baseline gap-x-2">
                    <span class="font-medium">{{ $event->typeLabel() }}</span>
                    <span class="text-gray-500">oleh {{ $event->actor?->name ?? 'sistem' }}</span>
                    <span class="text-xs text-gray-500">{{ $event->created_at?->format('d M Y H:i') }}</span>
                </div>
                @if (filled($event->note))
                    <div class="text-gray-600 dark:text-gray-400">{{ $event->note }}</div>
                @endif
            </li>
        @empty
            <li class="py-2 text-gray-500">Belum ada riwayat.</li>
        @endforelse
    </ul>
</x-filament::section>
