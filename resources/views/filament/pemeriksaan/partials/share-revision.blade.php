@php($shareUrl = $this->revisionShareUrl())
@if ($shareUrl)
    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:12px;margin:0 0 16px;border-radius:8px;background:#fffbeb;">
        <x-filament::button tag="a" :href="$shareUrl" target="_blank" rel="noopener" wire:click="notifyRevision"
            color="success" size="sm" icon="heroicon-o-paper-airplane">
            Bagikan lewat WA
        </x-filament::button>
        @if ($last = $this->lastRevisionNotice())
            <span style="font-size:12px;color:#6b7280;">Terakhir diberitahu: {{ $last->format('d M Y H:i') }}</span>
        @endif
    </div>
@endif
