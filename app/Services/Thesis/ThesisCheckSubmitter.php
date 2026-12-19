<?php

namespace App\Services\Thesis;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Models\ThesisCheck;
use App\Models\ThesisCheckEvent;
use App\Models\ThesisCheckRound;
use App\Models\User;
use App\Services\Drive\DriveUploader;
use App\Support\ThesisCheck\ThesisCheckCatalog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ThesisCheckSubmitter
{
    private const MIMES = [
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'doc' => 'application/msword',
        'pdf' => 'application/pdf',
    ];

    private const PUBLICATION_META = [
        'journal_name', 'journal_url', 'sinta_level', 'year', 'volume',
        'number', 'article_title', 'accreditation_status', 'evidence_kind',
    ];

    public function __construct(
        protected DriveUploader $drive,
        protected ThesisCheckEligibility $eligibility,
    ) {}

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, array{path: string, name: string}>  $files  kode => berkas sementara
     */
    public function submit(User $student, ThesisCheckKind $kind, array $meta, array $files): ThesisCheckRound
    {
        if (! $this->eligibility->isEligible($student)) {
            throw ValidationException::withMessages([
                'kind' => 'Tagihan ini belum tersedia untuk Anda.',
            ]);
        }

        $check = ThesisCheck::query()->where('user_id', $student->id)->where('kind', $kind->value)->first();
        $latest = $check?->latestRound;
        $labels = ThesisCheckCatalog::requirements($kind);

        if ($latest === null) {
            $required = array_keys($labels);
        } else {
            if ($latest->decision === null) {
                throw ValidationException::withMessages([
                    'kind' => 'Berkas Anda masih dalam pemeriksaan.',
                ]);
            }
            if ($latest->decision !== 'revision') {
                throw ValidationException::withMessages([
                    'kind' => 'Tagihan ini sudah terpenuhi.',
                ]);
            }
            $required = array_keys($latest->revision_items ?? []);
            if ($required === []) {
                throw ValidationException::withMessages([
                    'kind' => 'Tidak ada berkas yang diminta revisi.',
                ]);
            }
        }

        $this->validateFiles($labels, $required, $files);
        $meta = $this->resolveMeta($kind, $meta, $latest);

        $npm = (string) $student->username;
        $number = ($latest?->round ?? 0) + 1;
        $basePath = $check?->base_path ?? [now('Asia/Jakarta')->format('Y-m'), $npm];
        $folder = $kind === ThesisCheckKind::Similarity
            ? [...$basePath, 'similaritas-'.$number, 'bahan']
            : [...$basePath, 'publikasi-'.$number];

        $stored = [];
        foreach ($required as $code) {
            $ext = $this->extension($files[$code]['name']);
            try {
                $uploaded = $this->drive->upload($files[$code]['path'], $code.'-'.$npm.'.'.$ext, $folder, self::MIMES[$ext]);
            } catch (Throwable $e) {
                report($e);

                throw ValidationException::withMessages([
                    'files.'.$code => 'Gagal mengunggah '.$labels[$code].' ke Drive. Coba lagi beberapa saat.',
                ]);
            }
            $stored[$code] = [
                'url' => $uploaded->url,
                'drive_file_id' => $uploaded->id,
                'uploaded_at' => now()->toIso8601String(),
            ];
        }

        $this->beforePersist();

        return DB::transaction(function () use ($student, $kind, $basePath, $stored, $meta, $number) {
            $check = $this->lockedCheck($student, $kind, $basePath);

            $current = $check->rounds()->orderByDesc('round')->first();
            if ((int) $current?->round !== $number - 1 || ($current !== null && $current->decision !== 'revision')) {
                throw ValidationException::withMessages([
                    'kind' => 'Status pemeriksaan berubah. Muat ulang halaman lalu coba lagi.',
                ]);
            }

            $previous = $check->status;
            $round = $check->rounds()->create([
                'round' => (int) $check->rounds()->max('round') + 1,
                'files' => $stored,
                'meta' => $meta,
            ]);

            $check->update(['status' => ThesisCheckStatus::Submitted]);

            ThesisCheckEvent::create([
                'thesis_check_id' => $check->id,
                'round_id' => $round->id,
                'actor_id' => $student->id,
                'type' => 'submitted',
                'from_status' => $check->wasRecentlyCreated ? null : $previous->value,
                'to_status' => ThesisCheckStatus::Submitted->value,
            ]);

            return $round->setRelation('check', $check);
        });
    }

    /** Titik sambung antara validasi dan penyimpanan (dipakai tes). */
    protected function beforePersist(): void {}

    private function lockedCheck(User $student, ThesisCheckKind $kind, array $basePath): ThesisCheck
    {
        $find = fn () => ThesisCheck::query()
            ->where('user_id', $student->id)->where('kind', $kind->value)
            ->lockForUpdate()->first();

        $check = $find();
        if ($check !== null) {
            return $check;
        }

        try {
            return ThesisCheck::create([
                'user_id' => $student->id,
                'kind' => $kind,
                'status' => ThesisCheckStatus::Submitted,
                'base_path' => $basePath,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $find();
        }
    }

    /**
     * @param  array<string, string>  $labels
     * @param  list<string>  $required
     */
    private function validateFiles(array $labels, array $required, array $files): void
    {
        $errors = [];
        $maxKb = (int) config('thesis_checks.max_file_kb');

        foreach (array_keys($files) as $code) {
            if (! in_array($code, $required, true)) {
                $errors['files.'.$code] = 'Berkas '.($labels[$code] ?? $code).' tidak diminta pada pengajuan ini.';
            }
        }

        foreach ($required as $code) {
            $label = $labels[$code] ?? $code;
            $file = $files[$code] ?? null;

            if (blank($file['path'] ?? null) || ! is_file($file['path'])) {
                $errors['files.'.$code] = $label.' wajib diunggah.';

                continue;
            }

            $ext = $this->extension((string) ($file['name'] ?? ''));
            if (ThesisCheckCatalog::isWord($code)) {
                if (! in_array($ext, ['doc', 'docx'], true)) {
                    $errors['files.'.$code] = $label.' harus berformat Word (.doc/.docx).';

                    continue;
                }
            } elseif ($ext !== 'pdf') {
                $errors['files.'.$code] = $label.' harus berformat PDF.';

                continue;
            }

            if (filesize($file['path']) > $maxKb * 1024) {
                $errors['files.'.$code] = $label.' melebihi '.round($maxKb / 1024, 1).' MB.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @return array<string, mixed> */
    private function resolveMeta(ThesisCheckKind $kind, array $meta, ?ThesisCheckRound $latest): array
    {
        if ($kind !== ThesisCheckKind::Publication) {
            return [];
        }

        $meta = array_intersect_key($meta, array_flip(self::PUBLICATION_META));
        $merged = $latest === null ? $meta : array_merge($latest->meta ?? [], $meta);

        if ($latest !== null && $meta === []) {
            return $merged;
        }

        $errors = [];
        foreach (self::PUBLICATION_META as $name) {
            $value = $merged[$name] ?? null;
            if ($value !== null && ! is_scalar($value)) {
                $errors['meta.'.$name] = 'Data publikasi "'.$name.'" tidak valid.';

                continue;
            }
            if (blank($value)) {
                $errors['meta.'.$name] = 'Data publikasi "'.$name.'" wajib diisi.';
            }
        }
        if (! isset($errors['meta.journal_url']) && preg_match('#^https?://#i', (string) $merged['journal_url']) !== 1) {
            $errors['meta.journal_url'] = 'Tautan jurnal harus diawali http:// atau https://.';
        }
        if (! isset($errors['meta.evidence_kind']) && ! in_array($merged['evidence_kind'], ['LoA', 'Published'], true)) {
            $errors['meta.evidence_kind'] = 'Jenis bukti harus LoA atau Published.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $merged;
    }

    private function extension(string $name): string
    {
        return strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }
}
