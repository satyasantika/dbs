<?php

namespace App\Services\Examination;

use App\Models\ExamApplication;
use App\Support\ExamSlots;
use App\Support\Schedule\ScheduleConflict;
use App\Support\Schedule\ScheduleEntry;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Menempatkan, memindahkan, dan menghapus rencana jadwal pada pendaftaran ujian.
 */
class ExamPlanService
{
    private const PLAN_COLUMNS = [
        'plan_date', 'plan_slot', 'plan_room',
        'plan_online_link', 'plan_online_user', 'plan_online_password',
        'plan_examiner1_id', 'plan_examiner2_id', 'plan_examiner3_id', 'plan_guide1_id', 'plan_guide2_id',
    ];

    public function __construct(
        private readonly ExamScheduleBoardBuilder $board,
        private readonly ExamScheduleConflictDetector $detector,
    ) {}

    /**
     * @param  array<string, ?int>  $dosen  kunci ScheduleEntry::DOSEN_KEYS
     * @param  array{link?: ?string, user?: ?string, password?: ?string}  $online
     */
    public function place(ExamApplication $application, string $date, int $slot, ?string $room, array $dosen, array $online = []): ExamApplication
    {
        $room = $this->blankToNull($room);
        $link = $this->blankToNull($online['link'] ?? null);
        $isOnline = $link !== null || $room === null;

        if ($application->isScheduled()) {
            $this->fail('Pendaftaran ini sudah menjadi ujian, rencana tidak dapat diubah.');
        }
        if (! array_key_exists($slot, ExamSlots::all())) {
            $this->fail('Slot waktu tidak dikenal.');
        }
        if ($room !== null && ! in_array($room, ExamSlots::rooms(), true)) {
            $this->fail('Ruang tidak dikenal.');
        }
        // Daring dipilih bila $online diberikan; tautan boleh menyusul (pesan jatuh ke LURING).
        if ($room === null && $online === []) {
            $this->fail('Pilih ruang, atau Daring beserta data daringnya.');
        }

        $attributes = [
            'plan_date' => Carbon::parse($date)->toDateString(),
            'plan_slot' => $slot,
            'plan_room' => $room,
            'plan_online_link' => $isOnline ? $link : null,
            'plan_online_user' => $isOnline ? $this->blankToNull($online['user'] ?? null) : null,
            'plan_online_password' => $isOnline ? $this->blankToNull($online['password'] ?? null) : null,
        ];
        foreach (ScheduleEntry::DOSEN_KEYS as $key) {
            $id = $dosen[$key] ?? null;
            $attributes['plan_'.$key] = $id !== null && $id !== '' ? (int) $id : null;
        }

        $application->update($attributes);

        return $application;
    }

    /**
     * Bentrok yang melibatkan kandidat saja; rencana lama pendaftaran ini ditimpa kandidat.
     *
     * @param  array<string, ?int>  $dosen
     * @return array<int, ScheduleConflict>
     */
    public function conflictsFor(ExamApplication $application, string $date, int $slot, ?string $room, array $dosen): array
    {
        $board = $this->board->build($date);
        $key = 'plan:'.$application->id;

        $candidateDosen = [];
        foreach (ScheduleEntry::DOSEN_KEYS as $dosenKey) {
            $id = $dosen[$dosenKey] ?? null;
            $candidateDosen[$dosenKey] = $id !== null && $id !== '' ? (int) $id : null;
        }

        $candidate = new ScheduleEntry(
            key: $key,
            source: 'plan',
            id: $application->id,
            student: (string) ($application->student?->name ?? ''),
            typeLabel: (string) ($application->examType?->name ?? ''),
            slot: $slot,
            time: null,
            room: $this->blankToNull($room),
            dosen: $candidateDosen,
            offGridTime: false,
            movedInSintesys: false,
        );

        $entries = array_values(array_filter($board['entries'], fn (ScheduleEntry $e) => $e->key !== $key));
        $entries[] = $candidate;

        $conflicts = $this->detector->detect(
            $entries,
            $board['unavailabilities'],
            $board['fresh'],
            $this->board->dosenNames($entries, $board['unavailabilities']),
        );

        return array_values(array_filter($conflicts, fn (ScheduleConflict $c) => in_array($key, $c->entryKeys, true)));
    }

    public function clear(ExamApplication $application): void
    {
        if ($application->isScheduled()) {
            return;
        }

        $application->update(array_fill_keys(self::PLAN_COLUMNS, null));
    }

    private function blankToNull(?string $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['plan' => $message]);
    }
}
