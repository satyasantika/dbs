@extends('public.layout')

@section('title', $revoked ? 'Surat tidak berlaku' : 'Surat '.($s['full_number'] ?? $letter->full_number))

@section('content')
@if ($revoked)
    <div class="notice">
        <h1 style="margin:0 0 8px">Surat ini tidak berlaku</h1>
        <p>Nomor: <strong>{{ $letter->full_number }}</strong></p>
        <p>Dicabut pada {{ $revokedOn }}. Surat ini telah dicabut atau diganti oleh DBS; mintalah surat terbaru kepada mahasiswa yang bersangkutan.</p>
    </div>
@else
    @php
        $isSimilarity = ($s['kind'] ?? 'similarity') === 'similarity';
        $pub = $s['publication'] ?? [];
        $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', ''), '0'), ',');
        $safeUrl = fn ($u) => is_string($u) && preg_match('#^https?://#i', $u) === 1;
    @endphp
    <div class="toolbar noprint"><button type="button" onclick="window.print()">Cetak</button></div>

    <div class="kop">
        @foreach ($letterhead as $i => $line)
            <p class="{{ $i < 3 ? 'l'.($i + 1) : '' }}">{{ $line }}</p>
        @endforeach
    </div>

    <div class="center">
        <strong>DEWAN BIMBINGAN SKRIPSI</strong><br>
        <strong><u>{{ $isSimilarity ? 'KETERANGAN SIMILARITY INDEX' : 'KETERANGAN PUBLIKASI' }}</u></strong><br>
        <strong style="font-size:1.1em">Nomor: {{ $s['full_number'] ?? $letter->full_number }}</strong>
    </div>

    <p>Dewan Bimbingan Skripsi menerangkan bahwa mahasiswa berikut:</p>
    <table class="data">
        <tr><td>Nama</td><td>: {{ $s['student_name'] ?? '' }}</td></tr>
        <tr><td>NIM</td><td>: {{ $s['npm'] ?? '' }}</td></tr>
        <tr><td>Program Studi</td><td>: {{ $s['program'] ?? '' }}</td></tr>
        <tr><td>Jenjang</td><td>: {{ $s['level'] ?? '' }}</td></tr>
        <tr><td>Judul Skripsi</td><td>: {{ $s['title'] ?? '' }}</td></tr>
    </table>

    @if ($isSimilarity)
        <p>telah menjalani pemeriksaan similarity index dengan hasil sebagai berikut:</p>
        <div class="scroll">
            <table>
                <thead><tr><th>Bab</th><th>Similarity Index</th><th>Standard Index</th><th>Keterangan</th></tr></thead>
                <tbody>
                @foreach (($s['rows'] ?? []) as $row)
                    <tr>
                        <td>{{ $row['chapter'] ?? '' }}</td>
                        <td>{{ $fmt($row['percent'] ?? 0) }}%</td>
                        <td>maks. {{ $row['threshold'] ?? '' }}%</td>
                        <td>{{ $row['result'] ?? '' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p>Similarity Checker: {{ $s['checker_name'] ?? '-' }}</p>
        @if (! empty($s['attachments']))
            <p style="margin-bottom:0">Link lampiran:</p>
            <ul style="margin-top:0">
                @foreach ($s['attachments'] as $att)
                    <li>
                        @if ($safeUrl($att['url'] ?? null))
                            <a href="{{ $att['url'] }}" rel="noopener noreferrer">{{ $att['label'] ?? $att['url'] }}</a>
                        @else
                            {{ $att['label'] ?? '' }} {{ $att['url'] ?? '' }}
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        <p>Berdasarkan hasil pemeriksaan tersebut, mahasiswa yang bersangkutan dinyatakan memenuhi syarat similarity index dan dapat mendaftar sidang akhir skripsi.</p>
    @else
        <p>telah menerbitkan artikel dengan keterangan berikut:</p>
        <div class="scroll">
            <table class="data">
                <tr><td>Nama jurnal</td><td>: {{ $pub['journal_name'] ?? '' }}</td></tr>
                <tr><td>Tautan</td><td>:
                    @if ($safeUrl($pub['journal_url'] ?? null))
                        <a href="{{ $pub['journal_url'] }}" rel="noopener noreferrer">{{ $pub['journal_url'] }}</a>
                    @else
                        {{ $pub['journal_url'] ?? '' }}
                    @endif
                </td></tr>
                <tr><td>Level akreditasi Sinta</td><td>: {{ $pub['sinta_level'] ?? '' }}</td></tr>
                <tr><td>Status akreditasi</td><td>: {{ $pub['accreditation_status'] ?? '' }}</td></tr>
                <tr><td>Tahun / Volume / Nomor</td><td>: {{ $pub['year'] ?? '' }} / {{ $pub['volume'] ?? '' }} / {{ $pub['number'] ?? '' }}</td></tr>
                <tr><td>Judul artikel</td><td>: {{ $pub['article_title'] ?? '' }}</td></tr>
            </table>
        </div>
        @if (! empty($pub['note']))
            <p>{{ $pub['note'] }}</p>
        @endif
        @if (! empty($s['attachments']))
            <p style="margin-bottom:0">Link lampiran:</p>
            <ul style="margin-top:0">
                @foreach ($s['attachments'] as $att)
                    <li>
                        @if ($safeUrl($att['url'] ?? null))
                            <a href="{{ $att['url'] }}" rel="noopener noreferrer">{{ $att['label'] ?? $att['url'] }}</a>
                        @else
                            {{ $att['label'] ?? '' }} {{ $att['url'] ?? '' }}
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        <p>Berdasarkan keterangan tersebut, mahasiswa yang bersangkutan dinyatakan memenuhi persyaratan publikasi sesuai ketentuan.</p>
    @endif

    <div class="sign" style="margin-left:auto;max-width:300px">
        <p>{{ $s['city'] ?? '' }}, {{ $dateLong }}<br>{{ $s['signatory_title'] ?? 'Ketua DBS' }}</p>
        <br><br>
        <p><strong>{{ $s['signatory_name'] ?? '' }}</strong></p>
    </div>

    <p style="font-size:.9em">Tembusan:<br>1. Ketua Program Studi<br>2. Dosen Pembimbing</p>
@endif
@endsection
