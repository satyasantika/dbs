<div class="sp-grid-wrap">
    <table class="sp-grid">
        <caption class="sr-only">Grid jadwal ujian {{ $dateLabel }}: slot waktu per baris, ruang per kolom.</caption>
        <thead>
            <tr>
                <th scope="col">Slot</th>
                @foreach ($grid['columns'] as $columnLabel)
                    <th scope="col">{{ $columnLabel }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($grid['rows'] as $rowKey => $row)
                <tr wire:key="sp-row-{{ $rowKey }}" @class(['sp-row-offgrid' => $row['slot'] === null])>
                    <th scope="row">{{ $row['label'] }}</th>
                    @foreach ($row['cells'] as $columnKey => $cell)
                        <td wire:key="sp-cell-{{ $rowKey }}-{{ $columnKey }}" data-severity="{{ $cell['severity'] }}">
                            @foreach ($cell['entries'] as $entry)
                                @include('filament.dbs.pages.partials.schedule-planner-entry', ['entry' => $entry])
                            @endforeach

                            @if ($form['active'] && $cell['placeable'])
                                <button
                                    type="button"
                                    class="sp-cell-pick"
                                    wire:click="selectCell({{ $cell['slot'] }}, @js($cell['choice']))"
                                    aria-pressed="{{ $form['slot'] === $cell['slot'] && $form['room'] === $cell['choice'] ? 'true' : 'false' }}"
                                    aria-label="Pilih {{ $row['label'] }}, {{ $grid['columns'][$columnKey] }}"
                                >Pilih sel ini</button>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<p class="sp-muted">
    Rencana DBS bergaris putus-putus dan bertanda "Rencana"; ujian dari Sintesys bergaris penuh.
    Sel bentrok diberi tanda Merah (wajib dikonfirmasi saat menyimpan) atau Kuning (data Sintesys belum segar).
</p>
