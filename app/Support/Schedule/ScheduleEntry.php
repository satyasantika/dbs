<?php

namespace App\Support\Schedule;

/**
 * Satu ujian di papan jadwal: ujian tarikan Sintesys atau rencana DBS.
 */
final class ScheduleEntry
{
    public const DOSEN_KEYS = ['examiner1_id', 'examiner2_id', 'examiner3_id', 'guide1_id', 'guide2_id'];

    /**
     * @param  'sintesys'|'plan'  $source
     * @param  array<string, ?int>  $dosen  kunci DOSEN_KEYS
     */
    public function __construct(
        public readonly string $key,
        public readonly string $source,
        public readonly int $id,
        public readonly string $student,
        public readonly string $typeLabel,
        public readonly ?int $slot,
        public readonly ?string $time,
        public readonly ?string $room,
        public readonly array $dosen,
        public readonly bool $offGridTime,
        public readonly bool $movedInSintesys,
    ) {}

    /**
     * Id dosen yang terisi, tanpa duplikat.
     *
     * @return array<int, int>
     */
    public function dosenIds(): array
    {
        return array_values(array_unique(array_filter($this->dosen, fn ($id) => $id !== null)));
    }
}
