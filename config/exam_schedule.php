<?php

return [
    // Slot ujian (satu ujian = satu slot), sesuai C_5. Format H:i.
    'slots' => [
        ['07:00', '08:00'],
        ['08:05', '09:05'],
        ['09:10', '10:10'],
        ['10:15', '11:15'],
        ['11:20', '12:20'],
        ['12:50', '13:50'],
        ['13:55', '14:55'],
        ['15:00', '16:00'],
    ],

    // Ruang ujian luring.
    'rooms' => ['1', '2', '3', '4'],

    // Ambang kesegaran tarikan Sintesys per tanggal (jam).
    'fresh_hours' => 24,
];
