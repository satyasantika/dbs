{{-- $round: id ronde, $code: kode berkas, $entry: {drive_file_id,...} --}}
<div class="flex flex-wrap gap-2">
    <x-filament::button size="xs" color="gray" icon="heroicon-m-eye"
        wire:click="mountAction('preview', {{ \Illuminate\Support\Js::from(['round' => $round, 'code' => $code]) }})">
        Pratinjau
    </x-filament::button>
    <x-filament::button size="xs" color="gray" icon="heroicon-m-arrow-down-tray" tag="a" target="_blank" rel="noopener"
        :href="\App\Support\ThesisCheck\DriveLinks::download($entry['drive_file_id'])">
        Unduh
    </x-filament::button>
</div>
