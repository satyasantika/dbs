@extends('public.layout')

@section('title', 'Permintaan Revisi')

@section('content')
<h1 style="margin-top:0">Permintaan Revisi</h1>
@if ($resubmitted)
    <div class="notice">Revisi ini sudah diperbarui mahasiswa.</div>
@endif
<table class="data">
    <tr><td>Mahasiswa</td><td>: {{ $studentName }}</td></tr>
    <tr><td>Jenis</td><td>: {{ $kindLabel }}</td></tr>
    <tr><td>Ajuan</td><td>: Ajuan ke-{{ $roundNumber }}</td></tr>
</table>

<h2>Catatan per berkas</h2>
<div class="scroll">
    <table>
        <thead><tr><th>Berkas</th><th>Catatan</th></tr></thead>
        <tbody>
        @foreach ($items as $item)
            <tr><td>{{ $item['label'] }}</td><td>{{ $item['note'] }}</td></tr>
        @endforeach
        </tbody>
    </table>
</div>

<p>Buka menu Tagihan di DBS (login), lalu unggah ulang berkas yang diminta.</p>
<p class="noprint"><a class="btn" href="{{ $tagihanUrl }}">Buka menu Tagihan</a></p>
@endsection
