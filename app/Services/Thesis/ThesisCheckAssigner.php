<?php

namespace App\Services\Thesis;

use App\Enums\ThesisCheckStatus;
use App\Models\ExamRegistration;
use App\Models\GuideExaminer;
use App\Models\ThesisCheck;
use App\Models\ThesisCheckEvent;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ThesisCheckAssigner
{
    private const ROLE_COLUMNS = ['guide1_id', 'guide2_id', 'examiner1_id', 'examiner2_id', 'examiner3_id'];

    private const ACTIVE = [
        ThesisCheckStatus::Submitted,
        ThesisCheckStatus::InReview,
        ThesisCheckStatus::NeedsRevision,
    ];

    public function assign(ThesisCheck $check, User $assignee, User $by): void
    {
        $this->validate($check, $assignee, $by);

        DB::transaction(function () use ($check, $assignee, $by) {
            $locked = ThesisCheck::query()->whereKey($check->id)->lockForUpdate()->firstOrFail();
            $this->validateCheck($locked);
            $this->apply($locked, $assignee, $by);
            $check->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /** @param iterable<ThesisCheck> $checks */
    public function assignMany(iterable $checks, User $assignee, User $by): void
    {
        $checks = collect($checks);
        $this->validateActor($assignee, $by);

        foreach ($checks as $check) {
            $this->validate($check, $assignee, $by);
        }

        DB::transaction(function () use ($checks, $assignee, $by) {
            $locked = ThesisCheck::query()->whereIn('id', $checks->pluck('id'))
                ->orderBy('id')->lockForUpdate()->get();

            foreach ($locked as $row) {
                $this->validateCheck($row);
            }
            foreach ($locked as $row) {
                $this->apply($row, $assignee, $by);
            }
        });

        foreach ($checks as $check) {
            $check->refresh();
        }
    }

    public function hasConflict(ThesisCheck $check, User $candidate): bool
    {
        foreach ([ExamRegistration::class, GuideExaminer::class] as $model) {
            $found = $model::query()->where('user_id', $check->user_id)
                ->where(function ($q) use ($candidate) {
                    foreach (self::ROLE_COLUMNS as $column) {
                        $q->orWhere($column, $candidate->id);
                    }
                })->exists();

            if ($found) {
                return true;
            }
        }

        return false;
    }

    /** @return Collection<int, User> */
    public function candidates(ThesisCheck $check): Collection
    {
        $active = ThesisCheck::query()
            ->whereNotNull('assignee_id')
            ->whereIn('status', array_map(fn ($s) => $s->value, self::ACTIVE))
            ->selectRaw('assignee_id, count(*) as total')
            ->groupBy('assignee_id')
            ->pluck('total', 'assignee_id');

        return User::role('anggota dbs')->get()
            ->reject(fn (User $user) => $this->hasConflict($check, $user))
            ->each(fn (User $user) => $user->setAttribute('active_count', (int) ($active[$user->id] ?? 0)))
            ->sortBy([['active_count', 'asc'], ['name', 'asc']])
            ->values();
    }

    private function validateActor(User $assignee, User $by): void
    {
        if (! $by->can('assign thesis checks')) {
            throw ValidationException::withMessages([
                'assignee' => 'Anda tidak berwenang menugaskan pemeriksaan.',
            ]);
        }
        if (! $assignee->hasRole('anggota dbs')) {
            throw ValidationException::withMessages([
                'assignee' => 'Petugas harus berperan anggota DBS.',
            ]);
        }
    }

    private function validate(ThesisCheck $check, User $assignee, User $by): void
    {
        $this->validateActor($assignee, $by);
        $this->validateCheck($check);

        if ($this->hasConflict($check, $assignee)) {
            throw ValidationException::withMessages([
                'assignee' => $assignee->name.' tidak dapat ditugaskan karena menjadi pembimbing atau penguji mahasiswa ini.',
            ]);
        }
    }

    private function validateCheck(ThesisCheck $check): void
    {
        if (in_array($check->status, [ThesisCheckStatus::Met, ThesisCheckStatus::LetterIssued], true)) {
            throw ValidationException::withMessages([
                'check' => 'Tagihan ini sudah memenuhi syarat, penugasan tidak dapat diubah.',
            ]);
        }
    }

    private function apply(ThesisCheck $check, User $assignee, User $by): void
    {
        $oldId = $check->assignee_id;
        if ($oldId === $assignee->id) {
            return;
        }

        $from = $check->status;
        $note = null;
        $type = 'assigned';
        $to = $from;

        if ($oldId === null) {
            if ($from === ThesisCheckStatus::Submitted) {
                $to = ThesisCheckStatus::InReview;
            }
        } else {
            $type = 'reassigned';
            $note = 'Dipindahkan dari '.(User::find($oldId)?->name ?? '-').' ke '.$assignee->name.'.';
        }

        $check->update([
            'assignee_id' => $assignee->id,
            'assigned_by' => $by->id,
            'assigned_at' => now(),
            'status' => $to,
        ]);

        ThesisCheckEvent::create([
            'thesis_check_id' => $check->id,
            'actor_id' => $by->id,
            'type' => $type,
            'from_status' => $from->value,
            'to_status' => $to->value,
            'note' => $note,
            'created_at' => now(),
        ]);
    }
}
