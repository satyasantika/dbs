@if ($src)
    <iframe src="{{ $src }}" class="h-[70vh] w-full rounded-lg border-0" allow="autoplay" loading="lazy" title="Pratinjau berkas"></iframe>
@else
    <p class="text-sm text-gray-500">Berkas tidak ditemukan.</p>
@endif
