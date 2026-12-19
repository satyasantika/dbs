<?php

namespace App\Filament\Dbs\Pages;

use App\Models\ExamApplication;
use App\Models\ExaminerUnavailability;
use App\Models\User;
use App\Services\Examination\ExamPlanExport;
use App\Services\Examination\ExamPlanService;
use App\Services\Examination\ExamScheduleBoardBuilder;
use App\Services\Examination\LecturerExamAnnouncement;
use App\Services\Examination\SintesysScheduleRefresher;
use App\Services\Sintesys\SintesysException;
use App\Support\ExamRegistrationWhatsappLinks;
use App\Support\ExamSlots;
use App\Support\ExamWhatsappMessageData;
use App\Support\Schedule\ScheduleConflict;
use App\Support\Schedule\ScheduleEntry;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Penyusun jadwal ujian satu tanggal: grid slot × ruang, penempatan rencana, dan tanda bentrok.
 * Semua aturan bentrok ada di layanan; halaman ini hanya menyusun data untuk view.
 */
class SchedulePlanner extends Page
{
    public const ONLINE = 'daring';

    private const TIMEZONE = 'Asia/Jakarta';

    private const SEVERITY_RANK = ['warning' => 1, 'yellow' => 2, 'red' => 3];

    public const SEVERITY_LABELS = ['red' => 'Merah', 'yellow' => 'Kuning', 'warning' => 'Peringatan'];

    public const ROLE_LABELS = [
        'examiner1_id' => 'Penguji 1 (ketua)',
        'examiner2_id' => 'Penguji 2',
        'examiner3_id' => 'Penguji 3',
        'guide1_id' => 'Pembimbing 1',
        'guide2_id' => 'Pembimbing 2',
    ];

    protected static ?string $navigationIcon = 'heroicon-o-table-cells';

    protected static ?string $navigationGroup = 'Manajemen Ujian';

    protected static ?string $navigationLabel = 'Penyusun Jadwal';

    protected static ?string $title = 'Penyusun Jadwal Ujian';

    protected static ?string $slug = 'penyusun-jadwal';

    protected static ?int $navigationSort = 5;

    protected static string $view = 'filament.dbs.pages.schedule-planner';

    /** Tanggal yang dilihat, 'Y-m-d'. */
    public string $date = '';

    /**
     * Isian penempatan: application_id, slot, room ('' | ruang | ONLINE), dosen[DOSEN_KEYS], online[link,user,password].
     *
     * @var array<string, mixed>
     */
    public array $placement = [];

    /** Simpan terakhir tertahan karena bentrok merah; tombol "Simpan meski bentrok" tampil. */
    public bool $awaitingConfirmation = false;

    /** Teks di modal salin (ekspor Sintesys atau pesan grup dosen); tidak kosong berarti modal terbuka. */
    public string $exportText = '';

    public string $exportHeading = '';

    /** @var array<string, mixed>|null papan tanggal ini, dibangun sekali per permintaan */
    private ?array $board = null;

    /** @var array<int, array{code: string, name: string}>|null */
    private ?array $dosenDirectory = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->hasRole('admin') || $user->can('access exam/schedule-planner'));
    }

    public function mount(): void
    {
        $this->date = $this->today();
        $this->resetPlacement();
    }

    public function updatedDate(): void
    {
        $this->date = $this->normalizeDate($this->date);
        $this->awaitingConfirmation = false;
        $this->forgetBoard();
    }

    public function updatedPlacement(): void
    {
        $this->awaitingConfirmation = false;
    }

    public function shiftDate(int $days): void
    {
        $this->date = Carbon::parse($this->date)->addDays($days)->toDateString();
        $this->updatedDate();
    }

    public function goToToday(): void
    {
        $this->date = $this->today();
        $this->updatedDate();
    }

    /**
     * Pendaftaran yang belum menjadi ujian, termasuk yang sudah punya rencana.
     *
     * @return Collection<int, ExamApplication>
     */
    public function waitingApplications(): Collection
    {
        return ExamApplication::query()
            ->whereNull('exam_registration_id')
            ->with(['student', 'examType'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    // ---- Isian penempatan ------------------------------------------------

    public function selectApplication(int $applicationId): void
    {
        $application = ExamApplication::query()->findOrFail($applicationId);

        if ($application->isScheduled()) {
            $this->notifyLinked('Rencana tidak dapat diubah');

            return;
        }

        $hasPlan = $application->plan_date !== null;
        $dosen = [];
        foreach (ScheduleEntry::DOSEN_KEYS as $key) {
            $dosen[$key] = $application->{'plan_'.$key} !== null ? (string) $application->{'plan_'.$key} : '';
        }

        $this->placement = [
            'application_id' => $application->id,
            'slot' => $hasPlan && $application->plan_slot !== null ? (int) $application->plan_slot : ($this->placement['slot'] ?? null),
            'room' => $hasPlan ? ($application->plan_room ?? self::ONLINE) : ($this->placement['room'] ?? ''),
            'dosen' => $dosen,
            'online' => [
                'link' => (string) ($application->plan_online_link ?? ''),
                'user' => (string) ($application->plan_online_user ?? ''),
                'password' => (string) ($application->plan_online_password ?? ''),
            ],
        ];
        $this->awaitingConfirmation = false;
    }

    public function selectCell(int $slot, ?string $room): void
    {
        $this->placement['slot'] = $slot;
        $this->placement['room'] = $room ?? self::ONLINE;
        $this->awaitingConfirmation = false;
    }

    public function resetPlacement(): void
    {
        $this->placement = [
            'application_id' => null,
            'slot' => null,
            'room' => '',
            'dosen' => array_fill_keys(ScheduleEntry::DOSEN_KEYS, ''),
            'online' => ['link' => '', 'user' => '', 'password' => ''],
        ];
        $this->awaitingConfirmation = false;
    }

    public function submitPlacement(bool $confirmed = false): void
    {
        $p = $this->placement;

        if (blank($p['application_id'] ?? null)) {
            Notification::make()->warning()->title('Pilih pendaftaran terlebih dahulu')->send();

            return;
        }
        if (blank($p['slot'] ?? null) || blank($p['room'] ?? null)) {
            Notification::make()->warning()->title('Pilih slot dan ruang (atau Daring) terlebih dahulu')->send();

            return;
        }

        $room = $p['room'] === self::ONLINE ? null : (string) $p['room'];

        $this->savePlacement(
            (int) $p['application_id'],
            (int) $p['slot'],
            $room,
            (array) ($p['dosen'] ?? []),
            $room === null ? (array) ($p['online'] ?? []) : [],
            $confirmed,
        );
    }

    // ---- Aksi utama -------------------------------------------------------

    /**
     * @param  array<string, mixed>  $dosen  kunci ScheduleEntry::DOSEN_KEYS
     * @return array{red: array<int, string>, yellow: array<int, string>, warnings: array<int, string>}
     */
    public function previewPlacement(int $applicationId, int $slot, ?string $room, array $dosen): array
    {
        $application = ExamApplication::query()->with(['student', 'examType'])->findOrFail($applicationId);

        return $this->summarize($application, $slot, $this->blankToNull($room), $this->normalizeDosen($dosen));
    }

    /**
     * Room null berarti Daring; tautan daring boleh menyusul.
     *
     * @param  array<string, mixed>  $dosen
     * @param  array{link?: ?string, user?: ?string, password?: ?string}  $online
     */
    public function savePlacement(int $applicationId, int $slot, ?string $room, array $dosen, array $online = [], bool $confirmed = false): void
    {
        $application = ExamApplication::query()->with(['student', 'examType'])->findOrFail($applicationId);

        if ($application->isScheduled()) {
            $this->notifyLinked('Rencana tidak disimpan');

            return;
        }

        $room = $this->blankToNull($room);
        $dosen = $this->normalizeDosen($dosen);

        if ($this->unknownDosenIds($dosen) !== []) {
            Notification::make()->danger()
                ->title('Dosen tidak dikenal')
                ->body('Ada pilihan dosen yang tidak terdaftar sebagai dosen. Pilih ulang dari daftar.')
                ->send();

            return;
        }

        if ($room === null) {
            $online = array_merge(['link' => null, 'user' => null, 'password' => null], $online);
        }

        $summary = $this->summarize($application, $slot, $room, $dosen);

        if ($room === null && blank($online['link'] ?? null)) {
            $summary['warnings'][] = 'Daring tanpa tautan: pesan WhatsApp akan memakai mode LURING sampai tautan diisi.';
        }

        if ($summary['red'] !== [] && ! $confirmed) {
            $this->awaitingConfirmation = true;
            Notification::make()->warning()
                ->title('Ada bentrok merah, rencana belum disimpan')
                ->body($this->notificationBody($summary, 'Periksa lagi, atau tekan "Simpan meski bentrok" untuk tetap menyimpan.'))
                ->persistent()
                ->send();

            return;
        }

        try {
            app(ExamPlanService::class)->place($application, $this->date, $slot, $room, $dosen, $online);
        } catch (ValidationException $e) {
            Notification::make()->danger()
                ->title('Rencana tidak disimpan')
                ->body(collect($e->errors())->flatten()->first())
                ->send();

            return;
        }

        $this->forgetBoard();
        $this->resetPlacement();

        $hasNotes = $summary['red'] !== [] || $summary['yellow'] !== [] || $summary['warnings'] !== [];

        Notification::make()
            ->status($hasNotes ? 'warning' : 'success')
            ->title($hasNotes ? 'Rencana disimpan dengan catatan' : 'Rencana disimpan')
            ->body($hasNotes ? $this->notificationBody($summary) : null)
            ->persistent($hasNotes)
            ->send();
    }

    public function clearPlan(int $applicationId): void
    {
        $application = ExamApplication::query()->findOrFail($applicationId);

        if ($application->isScheduled()) {
            $this->notifyLinked('Rencana tidak dihapus');

            return;
        }

        app(ExamPlanService::class)->clear($application);
        $this->forgetBoard();

        if ((int) ($this->placement['application_id'] ?? 0) === $applicationId) {
            $this->resetPlacement();
        }

        Notification::make()->success()->title('Rencana dihapus')->send();
    }

    public function refreshFromSintesys(): void
    {
        try {
            $result = app(SintesysScheduleRefresher::class)->refresh($this->date);
        } catch (SintesysException|ConnectionException $e) {
            Notification::make()->danger()
                ->title('Gagal menarik data Sintesys')
                ->body($e->getMessage().' Grid tetap memakai data lama.')
                ->persistent()
                ->send();

            return;
        }

        $this->forgetBoard();
        $moved = count($result['moved']);
        $body = sprintf('%d ujian dari Sintesys pada tanggal ini. %d ujian lokal ditandai sudah dipindah di Sintesys.', $result['rows'], $moved);

        if ($moved > 0 && $result['rows'] === 0) {
            $body .= ' Sintesys tidak mengembalikan ujian sama sekali; pastikan ini benar sebelum mengikuti tanda tersebut.';
        }

        $new = (int) ($result['new'] ?? 0);
        if ($new > 0) {
            $body .= sprintf(' %d ujian baru di Sintesys belum disinkronkan; jalankan Sinkron dulu, lalu segarkan lagi. Data tanggal ini belum dianggap segar.', $new);
        }

        Notification::make()
            ->status($moved > 0 || $new > 0 ? 'warning' : 'success')
            ->title($new > 0 ? 'Ada ujian baru di Sintesys' : 'Data Sintesys ditarik')
            ->body($body)
            ->persistent($moved > 0 || $new > 0)
            ->send();
    }

    public function openExport(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->exportHeading = 'Salin untuk Sintesys';
        $this->exportText = app(ExamPlanExport::class)->text($this->date);
    }

    public function openLecturerAnnouncement(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->exportHeading = 'Pesan grup dosen';
        $this->exportText = app(LecturerExamAnnouncement::class)->text($this->date);
    }

    public function closeExport(): void
    {
        $this->exportText = '';
        $this->exportHeading = '';
    }

    // ---- Data untuk view ----------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'grid' => $this->grid(),
            'freshness' => $this->freshness(),
            'boardConflicts' => $this->boardConflicts(),
            'waiting' => $this->waitingList(),
            'form' => $this->placementForm(),
            'unavailabilities' => $this->unavailabilityList(),
            'dateLabel' => Carbon::parse($this->date)->translatedFormat('l, j F Y'),
            'severityLabels' => self::SEVERITY_LABELS,
        ];
    }

    /**
     * Grid siap tampil: kolom ruang dikonfigurasi + Daring + Ruang lain; baris slot + "Di luar slot" bila ada.
     *
     * @return array{columns: array<string, string>, rows: array<int|string, array{slot: ?int, label: string, cells: array<string, array<string, mixed>>}>}
     */
    public function grid(): array
    {
        $board = $this->board();
        $severities = $this->entrySeverities($board['conflicts']);
        $messages = $this->entryMessages($board['conflicts']);
        $rooms = ExamSlots::rooms();

        $columns = [];
        foreach ($rooms as $room) {
            $columns['room:'.$room] = 'Ruang '.$room;
        }
        $columns['online'] = 'Daring';
        $columns['other'] = 'Ruang lain';

        $emptyCells = function (?int $slot) use ($columns): array {
            $cells = [];
            foreach (array_keys($columns) as $column) {
                $placeable = $slot !== null && $column !== 'other';
                $cells[$column] = [
                    'slot' => $slot,
                    'choice' => match (true) {
                        str_starts_with($column, 'room:') => substr($column, 5),
                        $column === 'online' => self::ONLINE,
                        default => null,
                    },
                    'placeable' => $placeable,
                    'entries' => [],
                    'severity' => null,
                ];
            }

            return $cells;
        };

        $rows = [];
        foreach (ExamSlots::all() as $number => $slot) {
            $rows[$number] = ['slot' => $number, 'label' => $slot['label'], 'cells' => $emptyCells($number)];
        }

        foreach ($board['entries'] as $entry) {
            $rowKey = $entry->slot !== null && isset($rows[$entry->slot]) ? $entry->slot : 'offgrid';
            $rows[$rowKey] ??= ['slot' => null, 'label' => 'Di luar slot', 'cells' => $emptyCells(null)];

            $column = $this->columnFor($entry, $rooms);
            $severity = $entry->movedInSintesys ? null : ($severities[$entry->key] ?? null);

            $rows[$rowKey]['cells'][$column]['entries'][] = [
                'key' => $entry->key,
                'isPlan' => $entry->source === 'plan',
                'applicationId' => $entry->source === 'plan' ? $entry->id : null,
                'student' => $entry->student,
                'type' => $entry->typeLabel,
                'time' => $this->whenLabel($entry),
                'offGrid' => $entry->offGridTime,
                'room' => $column === 'other' ? $entry->room : null,
                'dosen' => $this->dosenCodes($entry),
                'moved' => $entry->movedInSintesys,
                'severity' => $severity,
                'severityLabel' => $severity !== null ? self::SEVERITY_LABELS[$severity] : null,
                'messages' => $entry->movedInSintesys ? [] : ($messages[$entry->key] ?? []),
            ];

            $current = $rows[$rowKey]['cells'][$column]['severity'];
            if ($severity !== null && ($current === null || self::SEVERITY_RANK[$severity] > self::SEVERITY_RANK[$current])) {
                $rows[$rowKey]['cells'][$column]['severity'] = $severity;
            }
        }

        return ['columns' => $columns, 'rows' => $rows];
    }

    /**
     * @return array{state: 'fresh'|'stale'|'never', text: string}
     */
    public function freshness(): array
    {
        $board = $this->board();
        $syncedAt = $board['syncedAt'];

        if ($syncedAt === null) {
            return ['state' => 'never', 'text' => 'Belum pernah ditarik dari Sintesys untuk tanggal ini. Bentrok dengan ujian Sintesys ditandai kuning.'];
        }

        $when = $syncedAt->copy()->timezone(self::TIMEZONE)->translatedFormat('j F Y, H.i').' WIB';

        if ($board['fresh']) {
            return ['state' => 'fresh', 'text' => 'Data Sintesys ditarik '.$when.'.'];
        }

        return [
            'state' => 'stale',
            'text' => sprintf('Data Sintesys terakhir ditarik %s (lebih dari %d jam lalu). Bentrok dengan ujian Sintesys ditandai kuning.', $when, ExamSlots::freshHours()),
        ];
    }

    /**
     * Pengajuan "tidak menguji" pada tanggal ini, siap tampil.
     *
     * @return array<int, array{name: string, range: string, note: ?string}>
     */
    public function unavailabilityList(): array
    {
        return (new EloquentCollection($this->board()['unavailabilities']))
            ->load('user:id,name')
            ->sortBy(fn (ExaminerUnavailability $u) => [(string) $u->user?->name, $u->slot_from ?? 0])
            ->map(fn (ExaminerUnavailability $u) => [
                'name' => (string) ($u->user?->name ?? 'Dosen #'.$u->user_id),
                'range' => $u->slot_from === null
                    ? 'Sehari penuh'
                    : ExamSlots::label((int) $u->slot_from).(($u->slot_to ?? $u->slot_from) > $u->slot_from ? ' s.d. '.ExamSlots::label((int) $u->slot_to) : ''),
                'note' => filled($u->note) ? (string) $u->note : null,
            ])
            ->values()
            ->all();
    }

    // ---- Penyusun data internal --------------------------------------------

    /**
     * @return array<int, array{severity: string, label: string, message: string}>
     */
    private function boardConflicts(): array
    {
        return collect($this->board()['conflicts'])
            ->sortByDesc(fn (ScheduleConflict $c) => self::SEVERITY_RANK[$c->severity])
            ->map(fn (ScheduleConflict $c) => [
                'severity' => $c->severity,
                'label' => self::SEVERITY_LABELS[$c->severity],
                'message' => $c->message,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function waitingList(): array
    {
        $selected = (int) ($this->placement['application_id'] ?? 0);

        return $this->waitingApplications()->map(function (ExamApplication $app) use ($selected) {
            $plan = null;
            $message = null;
            if ($app->plan_date !== null) {
                $message = ExamWhatsappMessageData::fromPlan($app);
                $plan = sprintf(
                    'Rencana %s, %s, %s',
                    Carbon::parse($app->plan_date)->translatedFormat('j M Y'),
                    $app->plan_slot !== null ? ExamSlots::label((int) $app->plan_slot) : '-',
                    $app->plan_room !== null ? 'Ruang '.$app->plan_room : 'Daring',
                );
            }

            return [
                'id' => $app->id,
                'student' => (string) ($app->student?->name ?? '-'),
                'nim' => (string) ($app->student?->username ?? ''),
                'type' => (string) ($app->examType?->name ?? ''),
                'plan' => $plan,
                'inviteUrl' => $message ? ExamRegistrationWhatsappLinks::inviteUrlFor($message) : null,
                'ralatUrl' => $message ? ExamRegistrationWhatsappLinks::ralatUrlFor($message) : null,
                'planOnDate' => $app->plan_date === $this->date,
                'selected' => $app->id === $selected,
            ];
        })->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function placementForm(): array
    {
        $p = $this->placement;
        $applicationId = blank($p['application_id'] ?? null) ? null : (int) $p['application_id'];
        $slot = blank($p['slot'] ?? null) ? null : (int) $p['slot'];
        $roomChoice = (string) ($p['room'] ?? '');

        $application = $applicationId !== null
            ? ExamApplication::query()->with(['student', 'examType'])->find($applicationId)
            : null;

        $preview = null;
        $notices = [];
        if ($application !== null && $slot !== null && $roomChoice !== '') {
            $room = $roomChoice === self::ONLINE ? null : $roomChoice;
            $preview = $this->summarize($application, $slot, $room, $this->normalizeDosen((array) ($p['dosen'] ?? [])));
        }
        if ($roomChoice === self::ONLINE && blank($p['online']['link'] ?? null)) {
            $notices[] = 'Daring tanpa tautan: pesan WhatsApp akan memakai mode LURING sampai tautan diisi.';
        }

        $rooms = [];
        foreach (ExamSlots::rooms() as $room) {
            $rooms[$room] = 'Ruang '.$room;
        }
        $rooms[self::ONLINE] = 'Daring';

        $slots = [];
        foreach (ExamSlots::all() as $number => $s) {
            $slots[$number] = $s['label'];
        }

        return [
            'active' => $application !== null,
            'application' => $application === null ? null : [
                'id' => $application->id,
                'student' => (string) ($application->student?->name ?? '-'),
                'type' => (string) ($application->examType?->name ?? ''),
                'target' => 'Akan ditempatkan pada '.Carbon::parse($this->date)->translatedFormat('l, j F Y'),
                'currentPlan' => $application->plan_date !== null && $application->plan_date !== $this->date
                    ? sprintf(
                        'Rencana saat ini: %s, %s, %s',
                        Carbon::parse($application->plan_date)->translatedFormat('l, j F Y'),
                        $application->plan_slot !== null ? ExamSlots::label((int) $application->plan_slot) : '-',
                        $application->plan_room !== null ? 'Ruang '.$application->plan_room : 'Daring',
                    )
                    : null,
            ],
            'slot' => $slot,
            'room' => $roomChoice,
            'isOnline' => $roomChoice === self::ONLINE,
            'slots' => $slots,
            'rooms' => $rooms,
            'roles' => self::ROLE_LABELS,
            'dosenOptions' => $this->dosenOptions($slot, $applicationId),
            'preview' => $preview === null ? null : [
                'red' => $preview['red'],
                'yellow' => $preview['yellow'],
                'warning' => $preview['warnings'],
            ],
            'previewClear' => $preview !== null && $preview['red'] === [] && $preview['yellow'] === [] && $preview['warnings'] === [],
            'notices' => $notices,
        ];
    }

    /**
     * Pilihan dosen bertanda berhalangan atau terpakai pada slot yang dipilih.
     *
     * @return array<int, string>
     */
    private function dosenOptions(?int $slot, ?int $applicationId): array
    {
        $board = $this->board();
        $unavailable = [];
        foreach ($board['unavailabilities'] as $u) {
            if ($slot === null ? $u->slot_from === null : $u->covers($slot)) {
                $unavailable[(int) $u->user_id] = true;
            }
        }

        $busy = [];
        if ($slot !== null) {
            foreach ($board['entries'] as $entry) {
                if ($entry->slot === $slot && ! $entry->movedInSintesys && $entry->key !== 'plan:'.$applicationId) {
                    foreach ($entry->dosenIds() as $id) {
                        $busy[$id] = true;
                    }
                }
            }
        }

        $options = [];
        foreach ($this->dosenDirectory() as $id => $dosen) {
            $label = $dosen['code'] !== $dosen['name'] ? $dosen['code'].' - '.$dosen['name'] : $dosen['name'];
            $marks = array_filter([
                isset($unavailable[$id]) ? 'berhalangan' : null,
                isset($busy[$id]) ? 'terpakai di slot ini' : null,
            ]);
            $options[$id] = $marks === [] ? $label : $label.' ('.implode(', ', $marks).')';
        }

        return $options;
    }

    /**
     * @param  array<string, ?int>  $dosen
     * @return array{red: array<int, string>, yellow: array<int, string>, warnings: array<int, string>}
     */
    private function summarize(ExamApplication $application, int $slot, ?string $room, array $dosen): array
    {
        $candidateKey = 'plan:'.$application->id;
        $conflicts = app(ExamPlanService::class)->conflictsFor($application, $this->date, $slot, $room, $dosen);
        $entries = collect($this->board()['entries'])->keyBy('key');

        $summary = ['red' => [], 'yellow' => [], 'warnings' => []];
        foreach ($conflicts as $conflict) {
            $otherKey = collect($conflict->entryKeys)->first(fn (string $key) => $key !== $candidateKey);
            $line = $this->conflictLine($conflict, $otherKey !== null ? $entries->get($otherKey) : null);
            $bucket = $conflict->severity === 'warning' ? 'warnings' : $conflict->severity;
            $summary[$bucket][] = $line;
        }

        return array_map(fn (array $lines) => array_values(array_unique($lines)), $summary);
    }

    private function conflictLine(ScheduleConflict $conflict, ?ScheduleEntry $other): string
    {
        $suffix = $conflict->severity === 'yellow' ? ' (data Sintesys belum segar)' : '';
        $who = $conflict->userId !== null ? $this->dosenCode($conflict->userId) : '';

        return match (true) {
            $conflict->kind === 'dosen' && $other !== null => sprintf(
                '%s juga menguji %s %s di %s, %s%s',
                $who, $other->student, $this->whenLabel($other), $this->whereLabel($other), $this->sourceLabel($other), $suffix,
            ),
            $conflict->kind === 'room' && $other !== null => sprintf(
                '%s sudah dipakai %s %s, %s%s',
                $this->whereLabel($other), $other->student, $this->whenLabel($other), $this->sourceLabel($other), $suffix,
            ),
            $conflict->kind === 'unavailable' => sprintf('%s mengajukan tidak menguji pada waktu ini%s', $who, $suffix),
            default => $conflict->message,
        };
    }

    /**
     * @param  array{red: array<int, string>, yellow: array<int, string>, warnings: array<int, string>}  $summary
     */
    private function notificationBody(array $summary, ?string $closing = null): string
    {
        $lines = [];
        foreach (['red' => 'Merah', 'yellow' => 'Kuning', 'warnings' => 'Peringatan'] as $bucket => $label) {
            foreach ($summary[$bucket] as $line) {
                $lines[] = e($label.': '.$line);
            }
        }
        if ($closing !== null) {
            $lines[] = e($closing);
        }

        return implode('<br>', $lines);
    }

    /**
     * @param  array<int, ScheduleConflict>  $conflicts
     * @return array<string, string>
     */
    private function entrySeverities(array $conflicts): array
    {
        $worst = [];
        foreach ($conflicts as $conflict) {
            foreach ($conflict->entryKeys as $key) {
                if (! isset($worst[$key]) || self::SEVERITY_RANK[$conflict->severity] > self::SEVERITY_RANK[$worst[$key]]) {
                    $worst[$key] = $conflict->severity;
                }
            }
        }

        return $worst;
    }

    /**
     * @param  array<int, ScheduleConflict>  $conflicts
     * @return array<string, array<int, string>>
     */
    private function entryMessages(array $conflicts): array
    {
        $messages = [];
        foreach ($conflicts as $conflict) {
            foreach ($conflict->entryKeys as $key) {
                $messages[$key][] = self::SEVERITY_LABELS[$conflict->severity].': '.$conflict->message;
            }
        }

        return $messages;
    }

    /**
     * @param  array<int, string>  $rooms
     */
    private function columnFor(ScheduleEntry $entry, array $rooms): string
    {
        if ($entry->room === null) {
            return 'online';
        }

        return in_array($entry->room, $rooms, true) ? 'room:'.$entry->room : 'other';
    }

    private function whenLabel(ScheduleEntry $entry): string
    {
        if ($entry->slot !== null && ! $entry->offGridTime) {
            return ExamSlots::label($entry->slot);
        }

        return $entry->time !== null ? str_replace(':', '.', $entry->time) : 'jam tidak diketahui';
    }

    private function whereLabel(ScheduleEntry $entry): string
    {
        if ($entry->room === null) {
            return 'Daring';
        }

        return in_array($entry->room, ExamSlots::rooms(), true) ? 'Ruang '.$entry->room : $entry->room;
    }

    private function sourceLabel(ScheduleEntry $entry): string
    {
        return $entry->source === 'sintesys' ? 'dari Sintesys' : 'rencana DBS';
    }

    private function dosenCodes(ScheduleEntry $entry): string
    {
        return implode(', ', array_map(fn (int $id) => $this->dosenCode($id), $entry->dosenIds()));
    }

    private function dosenCode(int $userId): string
    {
        $directory = $this->dosenDirectory();

        if (! isset($directory[$userId])) {
            $user = User::query()->find($userId);
            $name = (string) ($user?->name ?? 'Dosen #'.$userId);
            $this->dosenDirectory[$userId] = ['code' => filled($user?->initial) ? (string) $user->initial : $name, 'name' => $name];
        }

        return $this->dosenDirectory[$userId]['code'];
    }

    /**
     * @return array<int, array{code: string, name: string}>
     */
    private function dosenDirectory(): array
    {
        return $this->dosenDirectory ??= User::query()
            ->role('dosen')
            ->orderByRaw('initial IS NULL')
            ->orderBy('initial')
            ->orderBy('name')
            ->get(['id', 'name', 'initial'])
            ->mapWithKeys(fn (User $u) => [$u->id => [
                'code' => filled($u->initial) ? (string) $u->initial : (string) $u->name,
                'name' => (string) $u->name,
            ]])
            ->all();
    }

    /**
     * @param  array<string, ?int>  $dosen
     * @return array<int, int>
     */
    private function unknownDosenIds(array $dosen): array
    {
        $ids = array_values(array_unique(array_filter($dosen, fn ($id) => $id !== null)));

        if ($ids === []) {
            return [];
        }

        $known = User::query()->role('dosen')->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_diff($ids, $known));
    }

    /**
     * @param  array<string, mixed>  $dosen
     * @return array<string, ?int>
     */
    private function normalizeDosen(array $dosen): array
    {
        $normalized = [];
        foreach (ScheduleEntry::DOSEN_KEYS as $key) {
            $value = $dosen[$key] ?? null;
            $normalized[$key] = is_numeric($value) && (int) $value > 0 ? (int) $value : null;
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>
     */
    private function board(): array
    {
        return $this->board ??= app(ExamScheduleBoardBuilder::class)->build($this->date);
    }

    private function forgetBoard(): void
    {
        $this->board = null;
    }

    private function notifyLinked(string $title): void
    {
        Notification::make()->danger()
            ->title($title)
            ->body('Pendaftaran ini sudah menjadi ujian di Sintesys, rencana tidak dapat diubah.')
            ->send();
    }

    private function today(): string
    {
        return now(self::TIMEZONE)->toDateString();
    }

    private function normalizeDate(string $date): string
    {
        $date = trim($date);

        try {
            $parsed = Carbon::createFromFormat('!Y-m-d', $date)->toDateString();
        } catch (Throwable) {
            return $this->today();
        }

        return $parsed === $date ? $parsed : $this->today();
    }

    private function blankToNull(?string $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }
}
