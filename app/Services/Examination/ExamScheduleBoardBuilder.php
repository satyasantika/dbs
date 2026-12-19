<?php

namespace App\Services\Examination;

use App\Models\ExamApplication;
use App\Models\ExaminerUnavailability;
use App\Models\ExamRegistration;
use App\Models\User;
use App\Support\ExamSlots;
use App\Support\Schedule\ScheduleConflict;
use App\Support\Schedule\ScheduleEntry;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Mengumpulkan ujian Sintesys, rencana aktif, dan pengajuan berhalangan untuk satu tanggal.
 */
class ExamScheduleBoardBuilder
{
    public function __construct(
        private readonly SintesysSyncRecorder $recorder,
        private readonly ExamScheduleConflictDetector $detector = new ExamScheduleConflictDetector,
    ) {}

    /**
     * @return array{entries: array<int, ScheduleEntry>, unavailabilities: array<int, ExaminerUnavailability>, conflicts: array<int, ScheduleConflict>, syncedAt: ?Carbon, fresh: bool}
     */
    public function build(string $date): array
    {
        $date = Carbon::parse($date)->toDateString();

        $entries = array_merge($this->sintesysEntries($date), $this->planEntries($date));
        $unavailabilities = ExaminerUnavailability::query()->whereDate('date', $date)->get()->all();
        $fresh = $this->recorder->isFresh($date);

        return [
            'entries' => $entries,
            'unavailabilities' => $unavailabilities,
            'conflicts' => $this->detector->detect($entries, $unavailabilities, $fresh, $this->dosenNames($entries, $unavailabilities)),
            'syncedAt' => $this->recorder->syncedAt($date),
            'fresh' => $fresh,
        ];
    }

    /**
     * Id ExamRegistration yang sudah dipindah di Sintesys sejak tarikan terakhir.
     *
     * @return array<int, int>
     */
    protected function movedRegistrationIds(string $date): array
    {
        return array_map('intval', (array) Cache::get(SintesysScheduleRefresher::movedCacheKey($date), []));
    }

    /**
     * @return array<int, ScheduleEntry>
     */
    private function sintesysEntries(string $date): array
    {
        $moved = array_flip($this->movedRegistrationIds($date));
        $slots = ExamSlots::all();

        return ExamRegistration::query()
            ->with(['student', 'examtype'])
            ->whereDate('exam_date', $date)
            ->orderBy('exam_time')
            ->orderBy('id')
            ->get()
            ->map(function (ExamRegistration $reg) use ($moved, $slots) {
                $time = $this->normalizeTime($reg->exam_time);
                $slot = ExamSlots::slotForTime($time);

                return new ScheduleEntry(
                    key: 'sintesys:'.$reg->id,
                    source: 'sintesys',
                    id: $reg->id,
                    student: (string) ($reg->student?->name ?? ''),
                    typeLabel: (string) ($reg->examtype?->name ?? ''),
                    slot: $slot,
                    time: $time,
                    room: $this->normalizeRoom($reg->room),
                    dosen: $this->dosen(fn (string $key) => $reg->{$key}),
                    offGridTime: $slot === null || $slots[$slot]['start'] !== $time,
                    movedInSintesys: isset($moved[$reg->id]),
                );
            })
            ->all();
    }

    /**
     * @return array<int, ScheduleEntry>
     */
    private function planEntries(string $date): array
    {
        $slots = ExamSlots::all();

        return ExamApplication::query()
            ->withActivePlan()
            ->with(['student', 'examType'])
            ->where('plan_date', $date)
            ->orderBy('plan_slot')
            ->orderBy('id')
            ->get()
            ->map(function (ExamApplication $app) use ($slots) {
                $slot = $app->plan_slot !== null ? (int) $app->plan_slot : null;

                return new ScheduleEntry(
                    key: 'plan:'.$app->id,
                    source: 'plan',
                    id: $app->id,
                    student: (string) ($app->student?->name ?? ''),
                    typeLabel: (string) ($app->examType?->name ?? ''),
                    slot: $slot,
                    time: $slot !== null ? ($slots[$slot]['start'] ?? null) : null,
                    room: $this->normalizeRoom($app->plan_room),
                    dosen: $this->dosen(fn (string $key) => $app->{'plan_'.$key}),
                    offGridTime: false,
                    movedInSintesys: false,
                );
            })
            ->all();
    }

    /**
     * @return array<string, ?int>
     */
    private function dosen(callable $value): array
    {
        $dosen = [];
        foreach (ScheduleEntry::DOSEN_KEYS as $key) {
            $id = $value($key);
            $dosen[$key] = $id !== null ? (int) $id : null;
        }

        return $dosen;
    }

    /**
     * @param  array<int, ScheduleEntry>  $entries
     * @param  array<int, ExaminerUnavailability>  $unavailabilities
     * @return array<int, string>
     */
    public function dosenNames(array $entries, array $unavailabilities): array
    {
        $ids = array_map(fn (ExaminerUnavailability $u) => (int) $u->user_id, $unavailabilities);
        foreach ($entries as $entry) {
            array_push($ids, ...$entry->dosenIds());
        }

        if ($ids === []) {
            return [];
        }

        return User::query()->whereIn('id', array_unique($ids))->pluck('name', 'id')->all();
    }

    private function normalizeTime(mixed $time): ?string
    {
        if ($time === null || ! preg_match('/^(\d{1,2}):(\d{2})/', trim((string) $time), $m)) {
            return null;
        }

        return sprintf('%02d:%s', (int) $m[1], $m[2]);
    }

    private function normalizeRoom(mixed $room): ?string
    {
        $room = trim((string) ($room ?? ''));

        return $room === '' ? null : $room;
    }
}
