<?php

namespace App\Services\Examination;

use App\Models\ExamApplication;
use App\Models\ExamType;
use App\Models\User;
use App\Services\Drive\DriveUploader;
use App\Support\ExamRequirementCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ExamRegistrationSubmitter
{
    public const MAX_PER_TYPE = 3;

    public function __construct(protected DriveUploader $drive)
    {
    }

    /**
     * @param  array{title: ?string, ipk: float|string|null}  $data
     * @param  array<string, string>  $files  kode persyaratan => path berkas sementara
     */
    public function submit(User $student, ExamType $type, array $data, array $files): ExamApplication
    {
        $requirements = ExamRequirementCatalog::for($type->code);

        if ($requirements === []) {
            throw ValidationException::withMessages([
                'exam_type_id' => 'Jenis ujian ini belum bisa didaftarkan lewat DBS.',
            ]);
        }

        foreach ($requirements as $code => $label) {
            if (blank($files[$code] ?? null)) {
                throw ValidationException::withMessages([
                    'files.'.$type->code.'.'.$code => $label.' wajib diunggah.',
                ]);
            }
        }

        $npm = (string) $student->username;

        return DB::transaction(function () use ($student, $type, $data, $files, $requirements, $npm) {
            $existing = ExamApplication::query()
                ->where('user_id', $student->id)
                ->where('exam_type_id', $type->id)
                ->lockForUpdate()
                ->get();

            if ($existing->count() >= self::MAX_PER_TYPE) {
                throw ValidationException::withMessages([
                    'exam_type_id' => 'Sudah '.self::MAX_PER_TYPE.'× mendaftar jenis ujian ini.',
                ]);
            }

            if ($existing->contains(fn (ExamApplication $application): bool => ! $application->isScheduled())) {
                throw ValidationException::withMessages([
                    'exam_type_id' => 'Pendaftaran ujian ini sebelumnya belum dijadwalkan. Tunggu jadwal dari DBS.',
                ]);
            }

            $order = (int) $existing->max('application_order') + 1;

            $application = ExamApplication::create([
                'user_id' => $student->id,
                'exam_type_id' => $type->id,
                'application_order' => $order,
                'title' => $data['title'] ?? null,
                'ipk' => $data['ipk'] ?? null,
                'status' => 'submitted',
            ]);

            $folder = [now()->format('Y-m'), $npm, $type->code.'-'.$order];

            $stored = [];

            foreach ($requirements as $code => $label) {
                try {
                    $uploaded = $this->drive->upload($files[$code], $code.'-'.$npm.'.pdf', $folder);
                } catch (Throwable $e) {
                    throw new RuntimeException(
                        'Gagal mengunggah '.mb_strtolower($label).': '.$e->getMessage(),
                        previous: $e,
                    );
                }

                $stored[$code] = [
                    'url' => $uploaded->url,
                    'drive_file_id' => $uploaded->id,
                    'uploaded_at' => now()->toIso8601String(),
                ];
            }

            $application->update(['files' => $stored]);

            return $application;

        });
    }
}
