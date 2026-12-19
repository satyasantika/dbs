<x-filament::section compact>
    <x-slot name="heading">Bentrok dan peringatan pada tanggal ini</x-slot>

    @if ($boardConflicts === [])
        <p class="sp-muted">Tidak ada bentrok.</p>
    @else
        <ul class="sp-list">
            @foreach ($boardConflicts as $conflict)
                <li class="sp-list-item">
                    <span class="sp-tag sp-tag-{{ $conflict['severity'] }}">{{ $conflict['label'] }}</span>
                    <span>{{ $conflict['message'] }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</x-filament::section>
