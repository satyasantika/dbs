<?php

namespace App\Support\Schedule;

/**
 * Satu ujian di papan jadwal: ujian tarikan Sintesys atau rencana DBS.
 */
final class ScheduleEntry
{
    public const DOSEN_KEYS = ['examiner1_id', 'examiner2_id', 'examiner3_id', 'guide1_id', 'guide2_id'];

    /** Isian ruang bebas (Sintesys) yang sebenarnya berarti ujian daring. */
    public const ONLINE_ROOM_WORDS = ['daring', 'online', 'zoom'];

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
     * Ruang apa adanya (dipangkas); null bila kosong atau berupa kata daring.
     */
    public static function normalizeRoom(?string $room): ?string
    {
        $room = trim((string) $room);

        if ($room === '' || in_array(mb_strtolower(preg_replace('/\s+/', '', $room)), self::ONLINE_ROOM_WORDS, true)) {
            return null;
        }

        return $room;
    }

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
