<div role="status" aria-live="polite">
    @foreach ($form['notices'] as $notice)
        <div class="sp-list-item sp-entry-note">
            <span class="sp-tag sp-tag-warning">Peringatan</span>
            <span>{{ $notice }}</span>
        </div>
    @endforeach

    @if ($form['previewClear'])
        <p class="sp-muted">Tidak ada bentrok untuk penempatan ini.</p>
    @elseif ($form['preview'] !== null)
        <ul class="sp-list">
            @foreach ($form['preview'] as $severity => $lines)
                @foreach ($lines as $line)
                    <li class="sp-list-item">
                        <span class="sp-tag sp-tag-{{ $severity }}">{{ $severityLabels[$severity] }}</span>
                        <span>{{ $line }}</span>
                    </li>
                @endforeach
            @endforeach
        </ul>
    @endif
</div>
