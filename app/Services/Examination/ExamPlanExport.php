<?php

namespace App\Services\Examination;

use App\Models\ExamApplication;
use App\Models\User;
use App\Support\ExamSlots;
use App\Support\Schedule\ScheduleConflict;
use App\Support\Schedule\ScheduleEntry;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Teks rencana jadwal satu tanggal untuk disalin ke Sintesys: blok status (kesegaran data dan bentrok), lalu satu baris per rencana aktif.
 */
class ExamPlanExport
{
    private const TIMEZONE = 'Asia/Jakarta';

    private const SEVERITY_WORDS = ['red' => 'MERAH', 'yellow' => 'KUNING', 'warning' => 'PERINGATAN'];

    private const SEVERITY_RANK = ['red' => 3, 'yellow' => 2, 'warning' => 1];

    public function __construct(private readonly ExamScheduleBoardBuilder $builder) {}

    public function text(string $date): string
    {
        $date = Carbon::parse($date)->toDateString();
        $board = $this->builder->build($date);

        $status = array_merge([$this->freshnessLine($board['syncedAt'], $board['fresh'])], $this->conflictLines($board['conflicts']));
        $rows = $this->rows($date);

        return implode("\n", $status)."\n\n".($rows === [] ? 'Belum ada rencana pada tanggal ini.' : implode("\n", $rows));
    }

    private function freshnessLine(?Carbon $syncedAt, bool $fresh): string
    {
        if ($syncedAt === null) {
            return 'Data Sintesys belum pernah ditarik untuk tanggal ini.';
        }

        $when = $syncedAt->copy()->timezone(self::TIMEZONE)->translatedFormat('j F Y, H.i').' WIB';

        return $fresh
            ? 'Data Sintesys ditarik '.$when.'.'
            : sprintf('Data Sintesys terakhir ditarik %s (lebih dari %d jam lalu).', $when, ExamSlots::freshHours());
    }

    /**
     * @param  array<int, ScheduleConflict>  $conflicts
     * @return array<int, string>
     */
    private function conflictLines(array $conflicts): array
    {
        if ($conflicts === []) {
            return ['Tidak ada bentrok.'];
        }

        return collect($conflicts)
            ->sortByDesc(fn (ScheduleConflict $c) => self::SEVERITY_RANK[$c->severity] ?? 0)
            ->map(fn (ScheduleConflict $c) => (self::SEVERITY_WORDS[$c->severity] ?? strtoupper($c->severity)).': '.$c->message)
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function rows(string $date): array
    {
        $plans = ExamApplication::query()
            ->withActivePlan()
            ->with(['student', 'examType'])
            ->where('plan_date', $date)
            ->get();

        $initials = $this->initials($plans);

        return $plans
            ->sort(fn (ExamApplication $a, ExamApplication $b) => $this->sortKey($a) <=> $this->sortKey($b))
            ->map(function (ExamApplication $plan) use ($initials) {
                $room = trim((string) ($plan->plan_room ?? ''));
                $cells = [
                    (string) ($plan->student?->name ?? ''),
                    (string) ($plan->student?->username ?? ''),
                    (string) ($plan->examType?->name ?? ''),
                    $plan->plan_slot !== null ? ExamSlots::label((int) $plan->plan_slot) : '',
                    $room === '' ? 'Daring' : $room,
                ];

                foreach (ScheduleEntry::DOSEN_KEYS as $key) {
                    $id = $plan->{'plan_'.$key};
                    $cells[] = $id !== null ? ($initials[(int) $id] ?? '') : '';
                }

                return implode("\t", array_map(fn (string $c) => str_replace(["\t", "\r", "\n"], ' ', $c), $cells));
            })
            ->values()
            ->all();
    }

    /**
     * Slot dulu (tanpa slot terakhir), lalu ruang angka menurut nilainya, ruang bernama menurut abjad, tanpa ruang (daring) terakhir.
     *
     * @return array{0: int, 1: int, 2: float, 3: string, 4: int}
     */
    private function sortKey(ExamApplication $plan): array
    {
        $room = trim((string) ($plan->plan_room ?? ''));
        $rank = $room === '' ? 2 : (is_numeric($room) ? 0 : 1);

        return [
            $plan->plan_slot !== null ? (int) $plan->plan_slot : PHP_INT_MAX,
            $rank,
            $rank === 0 ? (float) $room : 0.0,
            $rank === 1 ? mb_strtolower($room) : '',
            (int) $plan->id,
        ];
    }

    /**
     * @param  Collection<int, ExamApplication>  $plans
     * @return array<int, string>
     */
    private function initials(Collection $plans): array
    {
        $ids = $plans
            ->flatMap(fn (ExamApplication $p) => array_map(fn (string $k) => $p->{'plan_'.$k}, ScheduleEntry::DOSEN_KEYS))
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        // Dosen tanpa kode ditulis dengan namanya, seperti di grid.
        return User::query()->whereIn('id', $ids)->get(['id', 'initial', 'name'])
            ->mapWithKeys(fn (User $user) => [
                (int) $user->id => trim((string) $user->initial) !== '' ? trim((string) $user->initial) : trim((string) $user->name),
            ])
            ->all();
    }
}
