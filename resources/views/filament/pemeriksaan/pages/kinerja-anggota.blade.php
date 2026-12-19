<x-filament-panels::page>
    <div class="flex flex-wrap items-end gap-3">
        <label class="text-sm">Dari
            <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="from" /></x-filament::input.wrapper>
        </label>
        <label class="text-sm">Sampai
            <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="to" /></x-filament::input.wrapper>
        </label>
    </div>

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5">
        <table class="w-full text-start text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                <tr>
                    <th class="px-3 py-2 text-start">Nama</th>
                    <th class="px-3 py-2 text-end">Tugas aktif</th>
                    <th class="px-3 py-2 text-end">Selesai (periode)</th>
                    <th class="px-3 py-2 text-end">Rata-rata waktu</th>
                    <th class="px-3 py-2 text-end">Terlambat (&gt; {{ config('thesis_checks.overdue_days') }} hari kerja)</th>
                    <th class="px-3 py-2 text-end">% revisi</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($this->rows() as $row)
                    <tr wire:key="member-{{ $row['member']->id }}">
                        <td class="px-3 py-2 font-medium">{{ $row['member']->name }}</td>
                        <td class="px-3 py-2 text-end">{{ $row['active'] }}</td>
                        <td class="px-3 py-2 text-end">{{ $row['finished'] }}</td>
                        <td class="px-3 py-2 text-end">{{ $this->hours($row['avg_hours']) }}</td>
                        <td class="px-3 py-2 text-end">{{ $row['overdue'] }}</td>
                        <td class="px-3 py-2 text-end">{{ $this->percent($row['revision_rate']) }}</td>
                        <td class="px-3 py-2 text-end">
                            <x-filament::link tag="button" wire:click="showTasks({{ $row['member']->id }})">Lihat tugas</x-filament::link>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-3 py-6 text-center text-gray-500">Tidak ada data. Periksa rentang tanggal.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($memberId)
        @include('filament.pemeriksaan.partials.member-tasks', ['tasks' => $this->tasks()])
    @endif
</x-filament-panels::page>
