<?php

namespace App\Services\Examination;

use App\Models\SintesysSyncDate;
use App\Support\ExamSlots;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class SintesysSyncRecorder
{
    public function record(string $from, string $to): void
    {
        $now = now();

        foreach (CarbonPeriod::create(Carbon::parse($from)->startOfDay(), Carbon::parse($to)->startOfDay()) as $day) {
            SintesysSyncDate::updateOrCreate(
                ['date' => $day->toDateString()],
                ['synced_at' => $now],
            );
        }
    }

    public function syncedAt(string $date): ?Carbon
    {
        return SintesysSyncDate::query()
            ->whereDate('date', Carbon::parse($date)->toDateString())
            ->first()?->synced_at;
    }

    public function isFresh(string $date): bool
    {
        $syncedAt = $this->syncedAt($date);

        return $syncedAt !== null && $syncedAt->gte(now()->subHours(ExamSlots::freshHours()));
    }
}
