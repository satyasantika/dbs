@php($shareUrl = $this->revisionShareUrl())
@if ($shareUrl)
    <div class="flex flex-wrap items-center gap-3 rounded-lg bg-warning-50 p-3 text-sm dark:bg-warning-500/10">
        <a href="{{ $shareUrl }}" target="_blank" rel="noopener" wire:click="notifyRevision"
           class="fi-btn fi-btn-size-sm fi-color-success inline-flex items-center gap-1 rounded-lg bg-success-600 px-3 py-1.5 font-semibold text-white hover:bg-success-500">
            Bagikan lewat WA
        </a>
        @if ($last = $this->lastRevisionNotice())
            <span class="text-xs text-gray-500">Terakhir diberitahu: {{ $last->format('d M Y H:i') }}</span>
        @endif
    </div>
@endif
