<div class="sp-entry" data-plan="{{ $entry['isPlan'] ? 1 : 0 }}" data-moved="{{ $entry['moved'] ? 1 : 0 }}" wire:key="sp-entry-{{ $entry['key'] }}">
    <div class="sp-entry-head">
        @if ($entry['isPlan'])
            <span class="sp-tag sp-tag-plan">Rencana</span>
        @endif
        @if ($entry['severityLabel'])
            <span class="sp-tag sp-tag-{{ $entry['severity'] }}">
                <x-filament::icon icon="heroicon-m-exclamation-triangle" />
                {{ $entry['severityLabel'] }}
            </span>
        @endif
        <span class="sp-entry-name">{{ $entry['student'] }}</span>
    </div>
    <div class="sp-entry-meta">
        {{ $entry['type'] }}@if ($entry['dosen'] !== '') · {{ $entry['dosen'] }}@endif
    </div>
    @if ($entry['offGrid'])
        <div class="sp-entry-note">Jam {{ $entry['time'] }} (di luar slot)</div>
    @endif
    @if ($entry['room'])
        <div class="sp-entry-note">Ruang: {{ $entry['room'] }}</div>
    @endif
    @if ($entry['moved'])
        <div class="sp-entry-note"><span class="sp-tag sp-tag-muted">Sudah dipindah di Sintesys</span></div>
    @endif
    @foreach ($entry['messages'] as $message)
        <div class="sp-entry-note">{{ $message }}</div>
    @endforeach
    @if ($entry['isPlan'])
        <div class="sp-entry-actions">
            <button type="button" class="sp-link" wire:click="selectApplication({{ $entry['applicationId'] }})">Ubah</button>
            <button
                type="button"
                class="sp-link sp-link-danger"
                wire:click="clearPlan({{ $entry['applicationId'] }})"
                wire:confirm="Hapus rencana {{ $entry['student'] }}?"
            >Hapus</button>
        </div>
    @endif
</div>
