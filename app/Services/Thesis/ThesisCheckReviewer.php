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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ThesisCheckReviewer
{
    private const ROMAN = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V'];

    public function __construct(protected DriveUploader $drive) {}

    /** @param array{path: string, name: string} $file */
    public function uploadChapterResult(ThesisCheck $check, int $chapter, array $file, User $by): void
    {
        $this->guardSimilarityChapter($check, $chapter);
        $this->guardFile($file);
        $round = $this->reviewableRound($check, $by);

        $npm = (string) $check->student()->value('username');
        $folder = [...($check->base_path ?? []), 'similaritas-'.$round->round, 'hasil-turnitin', 'bab-'.$chapter];

        try {
            $uploaded = $this->drive->upload($file['path'], ThesisCheckCatalog::resultCode($chapter).'-'.$npm.'.pdf', $folder, 'application/pdf');
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['file' => 'Gagal mengunggah hasil Bab '.self::ROMAN[$chapter].' ke Drive. Coba lagi beberapa saat.']);
        }

        $this->withLockedRound($check, $by, function (ThesisCheckRound $locked) use ($round, $chapter, $uploaded) {
            if ($locked->id !== $round->id) {
                throw $this->fail('check', 'Status pemeriksaan berubah. Muat ulang halaman lalu coba lagi.');
            }
            $files = $locked->files ?? [];
            $files[ThesisCheckCatalog::resultCode($chapter)] = [
                'url' => $uploaded->url,
                'drive_file_id' => $uploaded->id,
                'uploaded_at' => now()->toIso8601String(),
            ];
            $locked->update(['files' => $files]);
        });
    }

    public function setPercentage(ThesisCheck $check, int $chapter, float $percent, User $by): void
    {
        $this->guardSimilarityChapter($check, $chapter);
        if ($percent < 0 || $percent > 100) {
            throw $this->fail('percent', 'Persentase harus antara 0 dan 100.');
        }

        $this->withLockedRound($check, $by, function (ThesisCheckRound $round) use ($chapter, $percent) {
            $results = $round->results ?? [];
            $results['bab_'.$chapter] = $percent;
            $round->update(['results' => $results]);
        });
    }

    /** @return array{ok: bool, reasons: list<string>} */
    public function canDeclareMet(ThesisCheck $check): array
    {
        $reasons = [];

        if ($check->kind === ThesisCheckKind::Publication) {
            foreach (['loa' => 'LoA atau artikel terbit', 'korespondensi' => 'Bukti korespondensi'] as $code => $label) {
                if ($check->effectiveFile($code) === null) {
                    $reasons[] = $label.' belum diunggah mahasiswa';
                }
            }
            if (blank($check->latestRound()->first()?->meta['evidence_kind'] ?? null)) {
                $reasons[] = 'Jenis bukti publikasi belum diisi';
            }

            return ['ok' => $reasons === [], 'reasons' => $reasons];
        }

        $rounds = $check->rounds()->orderBy('round')->get();
        foreach (range(1, 5) as $k) {
            $label = 'Bab '.self::ROMAN[$k];
            $uploadedIn = $this->lastRound($rounds, fn ($r) => isset(($r->files ?? [])['bab_'.$k]));
            $percentIn = $this->lastRound($rounds, fn ($r) => isset(($r->results ?? [])['bab_'.$k]));
            $fileIn = $this->lastRound($rounds, fn ($r) => isset(($r->files ?? [])[ThesisCheckCatalog::resultCode($k)]));

            if ($percentIn === null || $percentIn->round < ($uploadedIn?->round ?? 0)) {
                $reasons[] = 'Persentase '.$label.' belum diisi';
            } else {
                $value = (float) $percentIn->results['bab_'.$k];
                $max = ThesisCheckCatalog::threshold($k);
                if ($value > $max) {
                    $reasons[] = 'Persentase '.$label.' ('.$this->number($value).'%) melebihi ambang '.$max.'%';
                }
            }
            if ($fileIn === null || $fileIn->round < ($uploadedIn?->round ?? 0)) {
                $reasons[] = 'Berkas hasil '.$label.' belum diunggah';
            }
        }

        return ['ok' => $reasons === [], 'reasons' => $reasons];
    }

    public function declareMet(ThesisCheck $check, User $by): void
    {
        $this->withLockedRound($check, $by, function (ThesisCheckRound $round, ThesisCheck $locked) use ($by) {
            $verdict = $this->canDeclareMet($locked);
            if (! $verdict['ok']) {
                throw ValidationException::withMessages(['check' => $verdict['reasons']]);
            }
            $from = $locked->status;
            $round->update(['decision' => 'met', 'decided_by' => $by->id, 'decided_at' => now()]);
            $locked->update(['status' => ThesisCheckStatus::Met]);
            $this->event($locked, $round, $by, 'met_declared', $from, ThesisCheckStatus::Met);
        });
    }

    /** @param array<string, string> $items kode berkas => catatan */
    public function requestRevision(ThesisCheck $check, User $by, array $items): ThesisCheckRound
    {
        $allowed = ThesisCheckCatalog::requirements($check->kind);
        $clean = [];
        foreach ($items as $code => $note) {
            if (! isset($allowed[$code])) {
                throw $this->fail('items', 'Berkas "'.$code.'" tidak dapat diminta revisi.');
            }
            if (trim((string) $note) === '') {
                throw $this->fail('items', 'Catatan revisi '.$allowed[$code].' wajib diisi.');
            }
            $clean[$code] = trim((string) $note);
        }
        if ($clean === []) {
            throw $this->fail('items', 'Pilih minimal satu berkas yang perlu direvisi.');
        }

        $result = null;
        $this->withLockedRound($check, $by, function (ThesisCheckRound $round, ThesisCheck $locked) use ($by, $clean, &$result) {
            $from = $locked->status;
            $round->update([
                'decision' => 'revision',
                'revision_items' => $clean,
                'revision_token' => Str::random(48),
                'decided_by' => $by->id,
                'decided_at' => now(),
            ]);
            $locked->update(['status' => ThesisCheckStatus::NeedsRevision]);
            $this->event($locked, $round, $by, 'revision_requested', $from, ThesisCheckStatus::NeedsRevision);
            $result = $round;
        });

        return $result;
    }

    public function returnToMember(ThesisCheck $check, User $ketua, string $note): void
    {
        if (! $ketua->can('assign thesis checks')) {
            throw $this->fail('check', 'Anda tidak berwenang mengembalikan pemeriksaan.');
        }
        if (trim($note) === '') {
            throw $this->fail('note', 'Catatan pengembalian wajib diisi.');
        }

        DB::transaction(function () use ($check, $ketua, $note) {
            $locked = ThesisCheck::query()->whereKey($check->id)->lockForUpdate()->firstOrFail();
            $round = $locked->rounds()->orderByDesc('round')->first();
            if ($locked->status !== ThesisCheckStatus::Met || $round === null) {
                throw $this->fail('check', 'Hanya tagihan berstatus memenuhi yang dapat dikembalikan.');
            }
            $round->update(['decision' => null, 'decided_by' => null, 'decided_at' => null, 'note' => trim($note)]);
            $locked->update(['status' => ThesisCheckStatus::InReview]);
            $this->event($locked, $round, $ketua, 'returned', ThesisCheckStatus::Met, ThesisCheckStatus::InReview, trim($note));
            $check->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /** Pemeriksaan awal tanpa kunci; dipakai sebelum unggah ke Drive. */
    private function reviewableRound(ThesisCheck $check, User $by): ThesisCheckRound
    {
        $fresh = ThesisCheck::query()->findOrFail($check->id);

        return $this->assertReviewable($fresh, $fresh->rounds()->orderByDesc('round')->first(), $by);
    }

    /** @param callable(ThesisCheckRound, ThesisCheck): void $callback */
    private function withLockedRound(ThesisCheck $check, User $by, callable $callback): void
    {
        DB::transaction(function () use ($check, $by, $callback) {
            $locked = ThesisCheck::query()->whereKey($check->id)->lockForUpdate()->firstOrFail();
            $round = $this->assertReviewable($locked, $locked->rounds()->orderByDesc('round')->first(), $by);
            $callback($round, $locked);
            $check->setRawAttributes($locked->getAttributes(), true);
        });
    }

    private function assertReviewable(ThesisCheck $check, ?ThesisCheckRound $round, User $by): ThesisCheckRound
    {
        if ($check->assignee_id === null || $check->assignee_id !== $by->id) {
            throw $this->fail('check', 'Hanya petugas yang ditugaskan yang dapat memproses pemeriksaan ini.');
        }
        if (! in_array($check->status, [ThesisCheckStatus::Submitted, ThesisCheckStatus::InReview], true)
            || $round === null || $round->decision !== null) {
            throw $this->fail('check', 'Pemeriksaan ini tidak sedang dalam tahap peninjauan.');
        }

        return $round;
    }

    private function guardSimilarityChapter(ThesisCheck $check, int $chapter): void
    {
        if ($check->kind !== ThesisCheckKind::Similarity) {
            throw $this->fail('check', 'Hanya pemeriksaan similaritas yang memiliki hasil per bab.');
        }
        if ($chapter < 1 || $chapter > 5) {
            throw $this->fail('chapter', 'Bab harus antara 1 dan 5.');
        }
    }

    /** @param array{path?: string, name?: string} $file */
    private function guardFile(array $file): void
    {
        $path = (string) ($file['path'] ?? '');
        if (strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'pdf') {
            throw $this->fail('file', 'Berkas hasil harus berformat PDF.');
        }
        if ($path === '' || ! is_file($path)) {
            throw $this->fail('file', 'Berkas hasil wajib diunggah.');
        }
        $maxKb = (int) config('thesis_checks.max_file_kb');
        if (filesize($path) > $maxKb * 1024) {
            throw $this->fail('file', 'Berkas hasil melebihi '.round($maxKb / 1024, 1).' MB.');
        }
    }

    /** Ronde terbaru (rounds urut naik) yang memenuhi syarat, atau null. */
    private function lastRound(iterable $rounds, callable $has): ?ThesisCheckRound
    {
        $found = null;
        foreach ($rounds as $round) {
            if ($has($round)) {
                $found = $round;
            }
        }

        return $found;
    }

    private function event(ThesisCheck $check, ThesisCheckRound $round, User $actor, string $type, ThesisCheckStatus $from, ThesisCheckStatus $to, ?string $note = null): void
    {
        ThesisCheckEvent::create([
            'thesis_check_id' => $check->id,
            'round_id' => $round->id,
            'actor_id' => $actor->id,
            'type' => $type,
            'from_status' => $from->value,
            'to_status' => $to->value,
            'note' => $note,
            'created_at' => now(),
        ]);
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',');
    }

    private function fail(string $key, string $message): ValidationException
    {
        return ValidationException::withMessages([$key => $message]);
    }
}
