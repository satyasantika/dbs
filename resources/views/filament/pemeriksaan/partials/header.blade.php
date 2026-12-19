@php
    $check = $this->getRecord();
    [$guide1, $guide2] = $this->guides();
@endphp
<x-filament::section>
    <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
        <div><dt class="text-gray-500">Mahasiswa</dt><dd class="font-medium">{{ $check->student?->name }}</dd></div>
        <div><dt class="text-gray-500">NPM</dt><dd class="font-medium">{{ $check->student?->username }}</dd></div>
        <div><dt class="text-gray-500">Angkatan</dt><dd class="font-medium">{{ $this->generation() }}</dd></div>
        <div><dt class="text-gray-500">Jenis</dt><dd class="font-medium">{{ $check->kind->label() }}</dd></div>
        <div><dt class="text-gray-500">Status</dt><dd><x-filament::badge :color="$check->status->color()">{{ $check->status->label() }}</x-filament::badge></dd></div>
        <div><dt class="text-gray-500">Petugas</dt><dd class="font-medium">{{ $check->assignee?->name ?? 'Belum ditugaskan' }}</dd></div>
        <div><dt class="text-gray-500">Pembimbing 1</dt><dd class="font-medium">{{ $guide1 ?? '-' }}</dd></div>
        <div><dt class="text-gray-500">Pembimbing 2</dt><dd class="font-medium">{{ $guide2 ?? '-' }}</dd></div>
    </dl>
</x-filament::section>
