<x-filament::section compact>
    <x-slot name="heading">Pendaftaran menunggu jadwal ({{ count($waiting) }})</x-slot>

    @if ($waiting === [])
        <p class="sp-muted">Tidak ada pendaftaran yang menunggu.</p>
    @else
        <ul class="sp-waiting">
            @foreach ($waiting as $item)
                <li class="sp-waiting-item" data-selected="{{ $item['selected'] ? 1 : 0 }}" wire:key="sp-waiting-{{ $item['id'] }}">
                    <div>
                        <div class="sp-entry-name">{{ $item['student'] }}</div>
                        <div class="sp-muted">{{ $item['nim'] }} · {{ $item['type'] }}</div>
                        @if ($item['plan'])
                            <div class="sp-entry-note"><span class="sp-tag sp-tag-plan">{{ $item['plan'] }}</span></div>
                        @endif
                    </div>
                    <x-filament::button
                        size="xs"
                        :color="$item['selected'] ? 'primary' : 'gray'"
                        wire:click="selectApplication({{ $item['id'] }})"
                        aria-label="Tempatkan {{ $item['student'] }}"
                    >{{ $item['plan'] ? 'Pindah' : 'Tempatkan' }}</x-filament::button>
                </li>
            @endforeach
        </ul>
    @endif
</x-filament::section>
