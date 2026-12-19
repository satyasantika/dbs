{{-- Gaya khusus halaman ini. Proyek tidak punya build Tailwind sendiri (lihat
     filament.shared.custom-styles), jadi tata letak grid memakai CSS biasa. --}}
<style>
    .sp-page { display: flex; flex-direction: column; gap: 1rem; }
    .sp-toolbar { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .5rem 1rem; }
    .sp-toolbar-date { display: flex; align-items: center; gap: .375rem; }
    .sp-freshness { display: flex; align-items: flex-start; gap: .5rem; font-size: .875rem; padding: .5rem .75rem; border-radius: .5rem; border: 1px solid; }
    .sp-freshness[data-state="fresh"] { background: #f0fdf4; border-color: #bbf7d0; color: #14532d; }
    .sp-freshness[data-state="stale"], .sp-freshness[data-state="never"] { background: #fffbeb; border-color: #fde68a; color: #78350f; }

    .sp-layout { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 1280px) { .sp-layout { grid-template-columns: minmax(0, 1fr) 22rem; } }
    .sp-main, .sp-side { display: flex; flex-direction: column; gap: 1rem; min-width: 0; }

    .sp-grid-wrap { overflow-x: auto; border: 1px solid #e5e7eb; border-radius: .5rem; background: #fff; }
    .sp-grid { border-collapse: collapse; width: 100%; min-width: 56rem; font-size: .8125rem; }
    .sp-grid th, .sp-grid td { border: 1px solid #e5e7eb; vertical-align: top; text-align: left; }
    .sp-grid thead th { background: #f9fafb; padding: .375rem .5rem; font-weight: 600; white-space: nowrap; }
    .sp-grid tbody th { background: #f9fafb; padding: .375rem .5rem; font-weight: 600; white-space: nowrap; width: 7rem; }
    .sp-grid td { padding: .25rem; min-width: 9rem; }
    .sp-grid td[data-severity="red"] { background: #fef2f2; box-shadow: inset 3px 0 0 #dc2626; }
    .sp-grid td[data-severity="yellow"] { background: #fffbeb; box-shadow: inset 3px 0 0 #d97706; }
    .sp-grid td[data-severity="warning"] { box-shadow: inset 3px 0 0 #6b7280; }
    .sp-row-offgrid th { color: #92400e; }

    .sp-entry { border: 1px solid #d1d5db; border-radius: .375rem; padding: .25rem .375rem; background: #fff; margin-bottom: .25rem; }
    .sp-entry[data-plan="1"] { border-style: dashed; border-color: #2563eb; background: #eff6ff; }
    .sp-entry[data-moved="1"] { opacity: .7; }
    .sp-entry[data-moved="1"] .sp-entry-name { text-decoration: line-through; }
    .sp-entry-head { display: flex; align-items: center; gap: .25rem; flex-wrap: wrap; }
    .sp-entry-name { font-weight: 600; }
    .sp-entry-meta { color: #4b5563; }
    .sp-entry-note { font-size: .75rem; color: #374151; }
    .sp-entry-actions { display: flex; gap: .5rem; margin-top: .125rem; }
    .sp-tag { display: inline-flex; align-items: center; gap: .125rem; font-size: .6875rem; font-weight: 600; padding: 0 .3rem; border-radius: .25rem; border: 1px solid currentColor; line-height: 1.25rem; }
    .sp-tag-red { color: #b91c1c; }
    .sp-tag-yellow { color: #92400e; }
    .sp-tag-warning { color: #374151; }
    .sp-tag-plan { color: #1d4ed8; }
    .sp-tag-muted { color: #6b7280; }
    .sp-tag svg { width: .75rem; height: .75rem; }
    .sp-cell-pick { display: block; width: 100%; text-align: center; font-size: .75rem; color: #1d4ed8; border: 1px dashed #93c5fd; border-radius: .375rem; padding: .125rem; }
    .sp-cell-pick:hover, .sp-cell-pick:focus-visible { background: #eff6ff; }
    .sp-cell-pick[aria-pressed="true"] { background: #dbeafe; border-style: solid; font-weight: 600; }
    .sp-link { color: #1d4ed8; font-size: .75rem; text-decoration: underline; }
    .sp-link-danger { color: #b91c1c; }
    .sp-link:focus-visible, .sp-cell-pick:focus-visible { outline: 2px solid #2563eb; outline-offset: 1px; }

    .sp-list { display: flex; flex-direction: column; gap: .25rem; font-size: .875rem; }
    .sp-list-item { display: flex; gap: .5rem; align-items: flex-start; }
    .sp-field { display: flex; flex-direction: column; gap: .25rem; font-size: .875rem; }
    .sp-field-label { font-weight: 500; color: #374151; }
    .sp-form { display: flex; flex-direction: column; gap: .75rem; }
    .sp-form-row { display: grid; grid-template-columns: 1fr 1fr; gap: .5rem; }
    .sp-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
    .sp-waiting { max-height: 28rem; overflow-y: auto; display: flex; flex-direction: column; gap: .25rem; }
    .sp-waiting-item { display: flex; justify-content: space-between; gap: .5rem; padding: .375rem .5rem; border-radius: .375rem; border: 1px solid #e5e7eb; font-size: .8125rem; }
    .sp-waiting-item[data-selected="1"] { border-color: #2563eb; background: #eff6ff; }
    .sp-waiting-links { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: .125rem; }
    .sp-muted { color: #6b7280; font-size: .8125rem; }
</style>
