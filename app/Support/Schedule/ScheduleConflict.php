<?php

namespace App\Support\Schedule;

final class ScheduleConflict
{
    /**
     * @param  'dosen'|'room'|'unavailable'|'dual_role'  $kind
     * @param  'red'|'yellow'|'warning'  $severity
     * @param  array<int, string>  $entryKeys
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $severity,
        public readonly array $entryKeys,
        public readonly ?int $userId,
        public readonly string $message,
    ) {}
}
