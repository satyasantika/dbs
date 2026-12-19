<?php

namespace App\Services\Examination;

use App\Models\ExamRegistration;
use App\Models\User;
use App\Support\ExamRegistrationWhatsappLinks;
use App\Support\LecturerMentionName;
use App\Support\Schedule\ScheduleEntry;
use Carbon\Carbon;

/**
 * Rekap jadwal menguji satu tanggal untuk grup WA dosen (seperti tab `dsn`):
 * judul, tautan jadwal, blok per dosen urut kode, lalu daftar @mention.
 */
class LecturerExamAnnouncement
{
    private const ROLE_LABELS = ['guide1_id' => 'P1', 'guide2_id' => 'P2'];

    public function __construct(private readonly ExamScheduleBoardBuilder $builder) {}

    public function text(string $date): string
    {
        $date = Carbon::parse($date)->toDateString();
        $title = '*Jadwal Menguji pada Hari '.Carbon::parse($date)->locale('id')->isoFormat('dddd (D MMMM YYYY)').'*';

        $entries = array_values(array_filter(
            $this->builder->build($date)['entries'],
            fn (ScheduleEntry $entry) => ! $entry->movedInSintesys,
        ));
        $lines = $this->linesPerDosen($entries);

        if ($lines === []) {
            return $title."\n\nTidak ada jadwal menguji pada tanggal ini.";
        }

        $dosen = $this->orderedDosen(array_keys($lines));

        $blocks = [];
        $mentions = [];
        foreach ($dosen as $user) {
            $rows = $lines[$user->id];
            usort($rows, fn (array $a, array $b) => [$a['time'] === null, $a['time']] <=> [$b['time'] === null, $b['time']]);

            $blocks[] = $user->name."\n".implode("\n", array_column($rows, 'line'));

            $mention = LecturerMentionName::from((string) $user->name);
            if ($mention !== '') {
                $mentions[] = '@'.$mention;
            }
        }

        return $title."\n"
            .ExamRegistrationWhatsappLinks::defaultScheduleLink()."\n\n"
            .implode("\n\n", $blocks)
            .($mentions !== [] ? "\n\n".implode(' ', $mentions) : '');
    }

    /**
     * Satu baris per ujian per dosen; peran ganda pada satu ujian digabung dalam satu baris.
     *
     * @param  array<int, ScheduleEntry>  $entries
     * @return array<int, array<int, array{time: ?string, line: string}>>
     */
    private function linesPerDosen(array $entries): array
    {
        $chiefs = $this->sintesysChiefs($entries);
        $lines = [];

        foreach ($entries as $entry) {
            $chiefId = $entry->source === 'sintesys'
                ? ($chiefs[$entry->id] ?? $entry->dosen['examiner1_id'] ?? null)
                : ($entry->dosen['examiner1_id'] ?? null);

            $prefix = sprintf(
                '(%s-%s) %s',
                $entry->room !== null ? 'R'.$entry->room : 'Daring',
                $entry->time !== null ? str_replace(':', '.', $entry->time) : '—',
                mb_strtoupper(trim($entry->student)),
            );

            foreach ($entry->dosenIds() as $userId) {
                $roles = [];
                if ($chiefId !== null && $userId === (int) $chiefId) {
                    $roles[] = 'ketua';
                }
                foreach (self::ROLE_LABELS as $key => $label) {
                    if ($entry->dosen[$key] === $userId) {
                        $roles[] = $label;
                    }
                }

                $lines[$userId][] = [
                    'time' => $entry->time,
                    'line' => $prefix.($roles !== [] ? ' ('.implode(', ', $roles).')' : ''),
                ];
            }
        }

        return $lines;
    }

    /**
     * Ketua penguji ujian Sintesys (chief_id); rencana memakai penguji 1.
     *
     * @param  array<int, ScheduleEntry>  $entries
     * @return array<int, int>
     */
    private function sintesysChiefs(array $entries): array
    {
        $ids = array_map(
            fn (ScheduleEntry $entry) => $entry->id,
            array_filter($entries, fn (ScheduleEntry $entry) => $entry->source === 'sintesys'),
        );

        if ($ids === []) {
            return [];
        }

        return ExamRegistration::query()
            ->whereIn('id', $ids)
            ->whereNotNull('chief_id')
            ->pluck('chief_id', 'id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Urut kode dosen (`users.initial`); dosen tanpa kode di akhir, urut nama.
     *
     * @param  array<int, int>  $ids
     * @return array<int, User>
     */
    private function orderedDosen(array $ids): array
    {
        return User::query()
            ->whereIn('id', $ids)
            ->get(['id', 'name', 'initial'])
            ->sortBy(fn (User $user) => [blank($user->initial) ? 1 : 0, (string) $user->initial, (string) $user->name, $user->id])
            ->values()
            ->all();
    }
}
