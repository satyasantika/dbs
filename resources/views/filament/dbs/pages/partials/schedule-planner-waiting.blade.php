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
                            <div class="sp-entry-note sp-waiting-links">
                                @if ($item['inviteUrl'])
                                    <x-filament::link :href="$item['inviteUrl']" target="_blank" rel="noopener" size="xs" icon="heroicon-m-chat-bubble-oval-left" aria-label="Undangan WhatsApp untuk {{ $item['student'] }}">Undangan</x-filament::link>
                                    <x-filament::link :href="$item['ralatUrl']" target="_blank" rel="noopener" size="xs" color="warning" icon="heroicon-m-arrow-path-rounded-square" aria-label="Ralat WhatsApp untuk {{ $item['student'] }}">Ralat</x-filament::link>
                                @else
                                    <span class="sp-muted">Tanpa nomor WhatsApp; undangan dan ralat tidak tersedia.</span>
                                @endif
                            </div>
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
