<?php

return [
    // Angkatan paling awal yang ditagih pemeriksaan similaritas dan publikasi.
    'start_year' => 2020,

    // Batas ukuran satu berkas unggahan (KB); jangan melebihi batas unggah sementara Livewire (12288 KB).
    'max_file_kb' => 10240,

    // Lewat berapa hari kerja sejak giliran anggota (penugasan atau pengajuan ulang), pemeriksaan dianggap terlambat.
    'overdue_days' => 3,

    // Ambang similaritas maksimum per bab (persen).
    'thresholds' => [
        1 => 35,
        2 => 45,
        3 => 35,
        4 => 35,
        5 => 30,
    ],

    // Baris kop surat publik. Redaksi perlu dicocokkan dengan templat Word resmi.
    'letterhead' => [
        'KEMENTERIAN PENDIDIKAN TINGGI, SAINS, DAN TEKNOLOGI',
        'UNIVERSITAS SILIWANGI',
        'FAKULTAS KEGURUAN DAN ILMU PENDIDIKAN',
        'PROGRAM STUDI PENDIDIKAN MATEMATIKA',
        'Jl. Siliwangi No. 24 Tasikmalaya 46115',
    ],

    'letters' => [
        'codes' => [
            'similarity' => 'Sim.Index/DBS/P.Mat/FKIP/UN.58',
            'publication' => 'Pub/DBS/P.Mat/FKIP/UN.58',
        ],
        // Angka awal nomor surat per jenis.
        'start' => [
            'similarity' => (int) env('THESIS_LETTER_START_SIMILARITY', 1),
            'publication' => (int) env('THESIS_LETTER_START_PUBLICATION', 1),
        ],
    ],
];
