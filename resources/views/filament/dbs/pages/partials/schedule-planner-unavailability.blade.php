<x-filament::section compact>
    <x-slot name="heading">Dosen tidak menguji pada tanggal ini</x-slot>

    @if ($unavailabilities === [])
        <p class="sp-muted">Tidak ada dosen yang menandai tidak menguji pada tanggal ini.</p>
    @else
        <ul class="sp-list">
            @foreach ($unavailabilities as $item)
                <li class="sp-list-item">
                    <span class="sp-entry-name">{{ $item['name'] }}</span>
                    <span>{{ $item['range'] }}</span>
                    @if ($item['note'])
                        <span class="sp-muted">{{ $item['note'] }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-filament::section>
