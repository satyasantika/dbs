<?php

namespace App\Services\Examination;

use App\Models\ExamApplication;
use App\Models\ExamRegistration;

/**
 * Menghubungkan pendaftaran mahasiswa (exam_applications) dengan ujian yang
 * dijadwalkan (exam_registrations), dan meneruskan link berkas ujian ke sana
 * supaya dosen penilai langsung bisa membukanya.
 */
class ExamApplicationLinker
{
    public const STATUS_WAITING = 'submitted';

    public const STATUS_SCHEDULED = 'scheduled';

    public function link(ExamRegistration $registration): ?ExamApplication
    {
        $application = ExamApplication::query()
            ->where('user_id', $registration->user_id)
            ->where('exam_type_id', $registration->exam_type_id)
            ->whereNull('exam_registration_id')
            ->orderBy('application_order')
            ->first();

        if (! $application) {
            return null;
        }

        $application->update([
            'exam_registration_id' => $registration->id,
            'status' => self::STATUS_SCHEDULED,
        ]);

        $url = $application->files['exam_file']['url'] ?? null;

        if (filled($url) && blank($registration->exam_file)) {
            $registration->forceFill(['exam_file' => $url])->saveQuietly();
        }

        return $application;
    }

    /**
     * @return array<int, int>
     */
    public function linkedApplicationIds(ExamRegistration $registration): array
    {
        return ExamApplication::query()
            ->where('exam_registration_id', $registration->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Setelah ujian yang terhubung dihapus (mis. dipindah di Sintesys): hubungkan
     * ulang ke ujian lain yang cocok dan belum terhubung, atau kembalikan pendaftaran
     * ke "menunggu jadwal" tanpa rencana lama supaya tidak muncul rencana hantu.
     *
     * @param  array<int, int>  $applicationIds
     */
    public function release(array $applicationIds): void
    {
        foreach (ExamApplication::query()->whereIn('id', $applicationIds)->get() as $application) {
            $application->update(['exam_registration_id' => null, 'status' => self::STATUS_WAITING]);

            foreach ($this->unlinkedRegistrationsFor($application) as $registration) {
                $this->link($registration);

                if ($application->fresh()->isScheduled()) {
                    continue 2;
                }
            }

            $application->update(array_fill_keys(ExamPlanService::PLAN_COLUMNS, null));
        }
    }

    /**
     * Ujian yang dibuat setelah pendaftaran ada (seperti saat link() berjalan pada `created`)
     * dan belum dimiliki pendaftaran mana pun.
     *
     * @return iterable<int, ExamRegistration>
     */
    private function unlinkedRegistrationsFor(ExamApplication $application): iterable
    {
        return ExamRegistration::query()
            ->where('user_id', $application->user_id)
            ->where('exam_type_id', $application->exam_type_id)
            ->where('created_at', '>=', $application->created_at)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('exam_applications')
                ->whereColumn('exam_applications.exam_registration_id', 'exam_registrations.id'))
            ->orderBy('exam_date')
            ->orderBy('id')
            ->get();
    }
}
