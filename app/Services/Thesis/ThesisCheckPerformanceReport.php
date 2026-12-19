<?php

namespace App\Services\Thesis;

use App\Enums\ThesisCheckStatus;
use App\Models\ThesisCheck;
use App\Models\ThesisCheckEvent;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class ThesisCheckPerformanceReport
{
    private const DECISIONS = ['met_declared', 'revision_requested'];

    /**
     * Kinerja tiap anggota DBS (urut nama). `active` dan `overdue` adalah kondisi saat ini;
     * `finished`, `avg_hours`, dan `revision_rate` dihitung dari keputusan dalam periode (inklusif).
     *
     * @return Collection<int, array{member: User, active: int, finished: int, avg_hours: ?float, overdue: int, revision_rate: ?float}>
     */
    public function forPeriod(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $members = User::role('anggota dbs')->orderBy('name')->get();
        $ids = $members->pluck('id');

        $active = ThesisCheck::whereIn('assignee_id', $ids)
            ->whereIn('status', $this->activeStatuses())
            ->get()
            ->groupBy('assignee_id');

        $decisions = ThesisCheckEvent::whereIn('actor_id', $ids)
            ->whereIn('type', self::DECISIONS)
            ->whereBetween('created_at', [$from, $to])
            ->get();

        $starts = ThesisCheckEvent::whereIn('thesis_check_id', $decisions->pluck('thesis_check_id')->unique())
            ->whereIn('type', ['assigned', 'reassigned'])
            ->orderBy('created_at')
            ->get()
            ->groupBy('thesis_check_id');

        $byMember = $decisions->groupBy('actor_id');

        return $members->map(function (User $member) use ($active, $byMember, $starts) {
            $mine = $active->get($member->id, collect());
            $events = $byMember->get($member->id, collect());

            return [
                'member' => $member,
                'active' => $mine->count(),
                'finished' => $events->count(),
                'avg_hours' => $this->averageHours($events, $starts),
                'overdue' => $mine->filter(fn (ThesisCheck $c) => $this->isOverdue($c))->count(),
                'revision_rate' => $events->isEmpty()
                    ? null
                    : round($events->where('type', 'revision_requested')->count() / $events->count(), 4),
            ];
        })->values();
    }

    /** Pemeriksaan aktif milik anggota, tertua dulu. */
    public function tasksFor(User $member): Collection
    {
        return ThesisCheck::with('student')
            ->where('assignee_id', $member->id)
            ->whereIn('status', $this->activeStatuses())
            ->orderBy('assigned_at')
            ->orderBy('id')
            ->get();
    }

    /** @return list<string> */
    private function activeStatuses(): array
    {
        return [
            ThesisCheckStatus::Submitted->value,
            ThesisCheckStatus::InReview->value,
            ThesisCheckStatus::NeedsRevision->value,
        ];
    }

    private function averageHours(Collection $events, Collection $starts): ?float
    {
        $hours = [];
        foreach ($events as $event) {
            $start = $starts->get($event->thesis_check_id, collect())
                ->filter(fn ($s) => $s->created_at->lte($event->created_at))
                ->last();
            if ($start) {
                $hours[] = $start->created_at->diffInSeconds($event->created_at, true) / 3600;
            }
        }

        return $hours ? round(array_sum($hours) / count($hours), 2) : null;
    }

    /**
     * Hari kerja (Senin–Jumat) sejak tanggal penugasan, tidak menghitung hari penugasan itu sendiri
     * tetapi menghitung hari ini. Tepat sebesar batas (mis. 3 hari kerja) belum terlambat.
     */
    private function isOverdue(ThesisCheck $check): bool
    {
        if ($check->assigned_at === null) {
            return false;
        }

        $day = $check->assigned_at->copy()->startOfDay();
        $today = now()->startOfDay();
        $elapsed = 0;
        while ($day->lt($today)) {
            $day = $day->addDay();
            if ($day->isWeekday()) {
                $elapsed++;
            }
        }

        return $elapsed > config('thesis_checks.overdue_days');
    }
}
