<?php

namespace App\Services\Thesis;

use App\Models\ExamRegistration;
use App\Models\User;
use App\Support\StudentGeneration;

class ThesisCheckEligibility
{
    /**
     * Tagihan muncul bila angkatan >= start_year dan seminar hasil
     * sudah lewat (exam_date sebelum hari ini, WIB), apa pun hasil kelulusannya.
     */
    public function isEligible(User $student): bool
    {
        if (StudentGeneration::fromUsername($student->username) < (int) config('thesis_checks.start_year')) {
            return false;
        }

        $today = now('Asia/Jakarta')->startOfDay()->toDateString();

        return ExamRegistration::query()
            ->where('user_id', $student->id)
            ->whereNotNull('exam_date')
            ->whereDate('exam_date', '<', $today)
            ->whereHas('examtype', fn ($q) => $q->where('code', 'semhas'))
            ->exists();
    }
}
