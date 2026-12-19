<?php

namespace App\Services\Examination;

use App\Models\ExaminerUnavailability;
use App\Support\Schedule\ScheduleConflict;
use App\Support\Schedule\ScheduleEntry;

/**
 * Pemeriksa bentrok murni untuk satu tanggal: tanpa query, tanpa facade.
 */
class ExamScheduleConflictDetector
{
    private const ROLE_LABELS = [
        'examiner1_id' => 'penguji 1',
        'examiner2_id' => 'penguji 2',
        'examiner3_id' => 'penguji 3',
        'guide1_id' => 'pembimbing 1',
        'guide2_id' => 'pembimbing 2',
    ];

    /**
     * @param  array<int, ScheduleEntry>  $entries
     * @param  array<int, ExaminerUnavailability>  $unavailabilities  pengajuan pada tanggal yang sama
     * @param  array<int, string>  $dosenNames  userId => nama/kode untuk pesan
     * @return array<int, ScheduleConflict>
     */
    public function detect(array $entries, array $unavailabilities, bool $sintesysFresh, array $dosenNames = []): array
    {
        $entries = array_values(array_filter($entries, fn (ScheduleEntry $e) => ! $e->movedInSintesys));
        $conflicts = [];

        foreach ($entries as $entry) {
            array_push($conflicts, ...$this->dualRoles($entry, $dosenNames));
        }

        $count = count($entries);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                array_push($conflicts, ...$this->pair($entries[$i], $entries[$j], $sintesysFresh, $dosenNames));
            }
        }

        foreach ($entries as $entry) {
            array_push($conflicts, ...$this->unavailable($entry, $unavailabilities, $dosenNames));
        }

        return $conflicts;
    }

    /**
     * @return array<int, ScheduleConflict>
     */
    private function dualRoles(ScheduleEntry $entry, array $dosenNames): array
    {
        $roles = [];
        foreach ($entry->dosen as $key => $userId) {
            if ($userId !== null) {
                $roles[$userId][] = self::ROLE_LABELS[$key] ?? $key;
            }
        }

        $conflicts = [];
        foreach ($roles as $userId => $labels) {
            if (count($labels) < 2) {
                continue;
            }

            $conflicts[] = new ScheduleConflict(
                kind: 'dual_role',
                severity: 'warning',
                entryKeys: [$entry->key],
                userId: $userId,
                message: sprintf('%s memegang dua peran (%s) pada ujian %s.', $this->name($userId, $dosenNames), implode(' dan ', $labels), $entry->student),
            );
        }

        return $conflicts;
    }

    /**
     * @return array<int, ScheduleConflict>
     */
    private function pair(ScheduleEntry $a, ScheduleEntry $b, bool $sintesysFresh, array $dosenNames): array
    {
        if (! $this->sameSlot($a, $b)) {
            return [];
        }

        $involvesSintesys = $a->source === 'sintesys' || $b->source === 'sintesys';
        $severity = $involvesSintesys && ! $sintesysFresh ? 'yellow' : 'red';
        $suffix = $severity === 'yellow' ? ' (data Sintesys belum segar)' : '';
        $keys = [$a->key, $b->key];
        $conflicts = [];

        foreach (array_intersect($a->dosenIds(), $b->dosenIds()) as $userId) {
            $conflicts[] = new ScheduleConflict(
                kind: 'dosen',
                severity: $severity,
                entryKeys: $keys,
                userId: $userId,
                message: sprintf('%s bentrok: ujian %s dan %s pada waktu yang sama.%s', $this->name($userId, $dosenNames), $a->student, $b->student, $suffix),
            );
        }

        $roomA = $this->normalizeRoom($a->room);
        $roomB = $this->normalizeRoom($b->room);

        if ($roomA !== null && $roomA === $roomB) {
            $conflicts[] = new ScheduleConflict(
                kind: 'room',
                severity: $severity,
                entryKeys: $keys,
                userId: null,
                message: sprintf('Ruang %s dipakai ujian %s dan %s pada waktu yang sama.%s', trim((string) $a->room), $a->student, $b->student, $suffix),
            );
        }

        return $conflicts;
    }

    /**
     * @param  array<int, ExaminerUnavailability>  $unavailabilities
     * @return array<int, ScheduleConflict>
     */
    private function unavailable(ScheduleEntry $entry, array $unavailabilities, array $dosenNames): array
    {
        $ids = $entry->dosenIds();
        $conflicts = [];
        $reported = [];

        foreach ($unavailabilities as $unavailability) {
            $userId = (int) $unavailability->user_id;

            if (isset($reported[$userId]) || ! in_array($userId, $ids, true) || ! $this->covers($unavailability, $entry->slot)) {
                continue;
            }

            $reported[$userId] = true;
            $conflicts[] = new ScheduleConflict(
                kind: 'unavailable',
                severity: 'red',
                entryKeys: [$entry->key],
                userId: $userId,
                message: sprintf('%s menandai tidak menguji pada waktu ujian %s.', $this->name($userId, $dosenNames), $entry->student),
            );
        }

        return $conflicts;
    }

    /**
     * Ujian tanpa slot (jam di luar semua slot) hanya tercakup oleh berhalangan sehari penuh.
     */
    private function covers(ExaminerUnavailability $unavailability, ?int $slot): bool
    {
        if ($slot === null) {
            return $unavailability->slot_from === null;
        }

        return $unavailability->covers($slot);
    }

    private function sameSlot(ScheduleEntry $a, ScheduleEntry $b): bool
    {
        if ($a->slot !== null || $b->slot !== null) {
            return $a->slot === $b->slot;
        }

        return $a->time !== null && $a->time === $b->time;
    }

    private function normalizeRoom(?string $room): ?string
    {
        $room = strtolower(trim((string) $room));

        return $room === '' ? null : $room;
    }

    private function name(int $userId, array $dosenNames): string
    {
        return $dosenNames[$userId] ?? 'Dosen #'.$userId;
    }
}
