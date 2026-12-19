<?php

namespace App\Services\Thesis;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Models\ClearanceLetter;
use App\Models\ExamApplication;
use App\Models\ExamRegistration;
use App\Models\ThesisCheck;
use App\Models\ThesisCheckEvent;
use App\Models\ThesisLetterCounter;
use App\Models\User;
use App\Support\ThesisCheck\PublicationNote;
use App\Support\ThesisCheck\ThesisCheckCatalog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LetterIssuer
{
    private const ROMAN = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V'];

    private const TIMEZONE = 'Asia/Jakarta';

    public function issue(ThesisCheck $check, User $by): ClearanceLetter
    {
        $this->guardActor($by);
        $ketua = $this->singleKetua();
        $now = now(self::TIMEZONE);
        $this->ensureCounter($check->kind, $now->year);

        return DB::transaction(function () use ($check, $by, $ketua, $now): ClearanceLetter {
            $locked = ThesisCheck::query()->whereKey($check->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [ThesisCheckStatus::Met, ThesisCheckStatus::LetterIssued], true)) {
                throw $this->fail('Surat hanya dapat diterbitkan untuk pemeriksaan yang berstatus memenuhi.');
            }
            $round = $locked->rounds()->orderByDesc('round')->first();
            if ($round === null) {
                throw $this->fail('Pemeriksaan belum memiliki ronde.');
            }

            $year = $now->year;
            $number = $this->nextNumber($locked->kind, $year);
            $code = (string) config('thesis_checks.letters.codes.'.$locked->kind->value);
            $fullNumber = sprintf('%04d/%s/%d', $number, $code, $year);

            foreach ($locked->letters()->whereNull('revoked_at')->get() as $old) {
                $old->update(['revoked_at' => now()]);
                $this->event($locked, $by, 'letter_revoked', $locked->status, $locked->status, $old->full_number, $old->round_id);
            }

            $letter = ClearanceLetter::create([
                'thesis_check_id' => $locked->id,
                'round_id' => $round->id,
                'kind' => $locked->kind,
                'year' => $year,
                'number' => $number,
                'full_number' => $fullNumber,
                'token' => $this->newToken(),
                'snapshot' => $this->snapshot($locked, $number, $fullNumber, $ketua, $now),
                'issued_by' => $by->id,
                'issued_at' => now(),
            ]);

            $from = $locked->status;
            $locked->update(['status' => ThesisCheckStatus::LetterIssued]);
            $this->event($locked, $by, 'letter_issued', $from, ThesisCheckStatus::LetterIssued, $fullNumber, $round->id);
            $check->setRawAttributes($locked->getAttributes(), true);

            return $letter;
        }, 3);
    }

    /** Pencabutan eksplisit (belum ada tombol di UI; disiapkan untuk pencabutan manual). */
    public function revoke(ClearanceLetter $letter, User $by): void
    {
        $this->guardActor($by);

        DB::transaction(function () use ($letter, $by) {
            // Urutan kunci sama dengan issue(): baris pemeriksaan dulu, lalu surat.
            $check = ThesisCheck::query()->whereKey($letter->thesis_check_id)->lockForUpdate()->firstOrFail();
            $locked = ClearanceLetter::query()->whereKey($letter->id)->lockForUpdate()->firstOrFail();
            if ($locked->revoked_at !== null) {
                return;
            }
            $locked->update(['revoked_at' => now()]);
            $this->event($check, $by, 'letter_revoked', $check->status, $check->status, $locked->full_number, $locked->round_id);
            $letter->setRawAttributes($locked->getAttributes(), true);
        });
    }

    private function guardActor(User $by): void
    {
        if (! $by->can('issue thesis letters')) {
            throw $this->fail('Anda tidak berwenang menerbitkan surat.');
        }
    }

    private function singleKetua(): User
    {
        $holders = User::role('ketua dbs')->get();
        if ($holders->count() !== 1) {
            throw $this->fail('Surat tidak dapat diterbitkan: harus ada tepat satu pengguna dengan peran ketua dbs (saat ini '.$holders->count().'). Minta admin memperbaiki pemegang peran.');
        }

        return $holders->first();
    }

    private function nextNumber(ThesisCheckKind $kind, int $year): int
    {
        $counter = $this->lockedCounter($kind, $year);
        $next = $counter->last_number + 1;
        $counter->update(['last_number' => $next]);

        return $next;
    }

    /** Dibuat di luar transaksi (autocommit) agar tidak ada gap lock yang menahan antar-pernyataan. */
    private function ensureCounter(ThesisCheckKind $kind, int $year): void
    {
        $first = ! ThesisLetterCounter::query()->where('kind', $kind->value)->exists();
        $start = $first ? max(0, (int) config('thesis_checks.letters.start.'.$kind->value, 1) - 1) : 0;

        ThesisLetterCounter::insertOrIgnore([
            'kind' => $kind->value,
            'year' => $year,
            'last_number' => $start,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function lockedCounter(ThesisCheckKind $kind, int $year): ThesisLetterCounter
    {
        return ThesisLetterCounter::query()->where('kind', $kind->value)->where('year', $year)->lockForUpdate()->firstOrFail();
    }

    private function newToken(): string
    {
        do {
            $token = Str::random(48);
        } while (ClearanceLetter::query()->where('token', $token)->exists());

        return $token;
    }

    /** @return array<string, mixed> */
    private function snapshot(ThesisCheck $check, int $number, string $fullNumber, User $ketua, Carbon $now): array
    {
        $student = $check->student;
        $meta = $check->rounds()->orderByDesc('round')->first()?->meta ?? [];

        $snapshot = [
            'number' => $number,
            'full_number' => $fullNumber,
            'kind' => $check->kind->value,
            'student_name' => $student->name,
            'npm' => $student->username,
            'program' => 'Pendidikan Matematika',
            'level' => 'S1',
            'title' => $this->title($student),
            'checker_name' => $check->assignee?->name,
            'signatory_name' => $ketua->name,
            'signatory_title' => 'Ketua DBS',
            'city' => 'Tasikmalaya',
            'date' => $now->format('Y-m-d'),
        ];

        if ($check->kind === ThesisCheckKind::Similarity) {
            $snapshot['rows'] = $this->rows($check);
            $snapshot['attachments'] = $this->similarityAttachments($check);
        } else {
            $snapshot['publication'] = [
                'journal_name' => $meta['journal_name'] ?? null,
                'journal_url' => $meta['journal_url'] ?? null,
                'sinta_level' => $meta['sinta_level'] ?? null,
                'year' => $meta['year'] ?? null,
                'volume' => $meta['volume'] ?? null,
                'number' => $meta['number'] ?? null,
                'article_title' => $meta['article_title'] ?? null,
                'accreditation_status' => $meta['accreditation_status'] ?? null,
                'evidence_kind' => $meta['evidence_kind'] ?? null,
                'note' => PublicationNote::from($meta),
            ];
            $snapshot['attachments'] = $this->publicationAttachments($check);
        }

        return $snapshot;
    }

    /** @return list<array{chapter: string, percent: float, threshold: int, result: string}> */
    private function rows(ThesisCheck $check): array
    {
        $rows = [];
        foreach ($check->effectivePercentages() as $chapter => $percent) {
            $rows[] = [
                'chapter' => 'Bab '.self::ROMAN[$chapter],
                'percent' => $percent,
                'threshold' => ThesisCheckCatalog::threshold($chapter),
                'result' => 'Memenuhi syarat',
            ];
        }

        return $rows;
    }

    /** @return list<array{label: string, url: string}> */
    private function similarityAttachments(ThesisCheck $check): array
    {
        $out = [];
        foreach (range(1, 5) as $k) {
            $file = $check->effectiveFile(ThesisCheckCatalog::resultCode($k));
            if ($file !== null && ! empty($file['url'])) {
                $out[] = ['label' => 'Hasil Turnitin Bab '.self::ROMAN[$k], 'url' => $file['url']];
            }
        }

        return $out;
    }

    /** @return list<array{label: string, url: string}> */
    private function publicationAttachments(ThesisCheck $check): array
    {
        $out = [];
        foreach (['loa' => 'LoA atau artikel terbit', 'korespondensi' => 'Bukti korespondensi'] as $code => $label) {
            $file = $check->effectiveFile($code);
            if ($file !== null && ! empty($file['url'])) {
                $out[] = ['label' => $label, 'url' => $file['url']];
            }
        }

        return $out;
    }

    private function title(User $student): string
    {
        $title = ExamApplication::query()->where('user_id', $student->id)
            ->whereNotNull('title')->where('title', '!=', '')->latest('id')->value('title');
        $title ??= ExamRegistration::query()->where('user_id', $student->id)
            ->whereNotNull('title')->where('title', '!=', '')->latest('id')->value('title');

        return trim((string) $title) !== '' ? trim((string) $title) : '-';
    }

    private function event(ThesisCheck $check, User $actor, string $type, ThesisCheckStatus $from, ThesisCheckStatus $to, ?string $note, ?int $roundId): void
    {
        ThesisCheckEvent::create([
            'thesis_check_id' => $check->id,
            'round_id' => $roundId,
            'actor_id' => $actor->id,
            'type' => $type,
            'from_status' => $from->value,
            'to_status' => $to->value,
            'note' => $note,
            'created_at' => now(),
        ]);
    }

    private function fail(string $message): ValidationException
    {
        return ValidationException::withMessages(['letter' => $message]);
    }
}
