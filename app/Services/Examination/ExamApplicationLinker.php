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
            'status' => 'scheduled',
        ]);

        $url = $application->files['exam_file']['url'] ?? null;

        if (filled($url) && blank($registration->exam_file)) {
            $registration->forceFill(['exam_file' => $url])->saveQuietly();
        }

        return $application;
    }
}
