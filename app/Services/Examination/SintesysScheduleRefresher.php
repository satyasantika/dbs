<?php

namespace App\Services\Examination;

use App\Models\ExamRegistration;
use App\Support\ExamSlots;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Menarik ulang Sintesys untuk satu tanggal (hanya baca) dan menandai ujian lokal
 * yang sudah tidak ada di Sintesys. Tidak pernah menulis atau menghapus exam_registrations.
 * Ujian baru di Sintesys tidak bisa ditampilkan tanpa Sinkron, jadi selama masih ada
 * yang baru tanggal itu tidak dicatat segar.
 */
class SintesysScheduleRefresher
{
    public function __construct(
        private readonly SintesysExamRegistrationImporter $importer,
        private readonly SintesysSyncRecorder $recorder,
    ) {}

    public static function movedCacheKey(string $date): string
    {
        return 'sintesys-moved:'.$date;
    }

    /**
     * @return array{moved: array<int, int>, rows: int, new: int}
     *
     * @throws \App\Services\Sintesys\SintesysException
     */
    public function refresh(string $date): array
    {
        $date = Carbon::parse($date)->toDateString();

        $preview = $this->importer->preview($date, $date);
        $new = (int) $preview['baru'];

        if ($new === 0) {
            $this->recorder->record($date, $date);
        }

        $present = SintesysExamRegistrationImporter::presentKeys($preview['rows']);

        $moved = ExamRegistration::query()
            ->with('student:id,username')
            ->whereDate('exam_date', $date)
            ->orderBy('id')
            ->get()
            ->reject(fn (ExamRegistration $reg) => isset($present[SintesysExamRegistrationImporter::registrationKey($reg)]))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        Cache::put(self::movedCacheKey($date), $moved, now()->addHours(ExamSlots::freshHours()));

        return ['moved' => $moved, 'rows' => $preview['total'], 'new' => $new];
    }
}
