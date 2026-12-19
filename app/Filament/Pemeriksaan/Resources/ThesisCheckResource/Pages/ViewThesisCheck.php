<?php

namespace App\Filament\Pemeriksaan\Resources\ThesisCheckResource\Pages;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Filament\Pemeriksaan\Resources\ThesisCheckResource;
use App\Models\ExamRegistration;
use App\Models\GuideExaminer;
use App\Models\ThesisCheckRound;
use App\Services\Thesis\ThesisCheckNotifier;
use App\Services\Thesis\ThesisCheckReviewer;
use App\Support\StudentGeneration;
use App\Support\ThesisCheck\DriveLinks;
use App\Support\ThesisCheck\ThesisCheckCatalog;
use App\Support\ThesisCheck\ThesisCheckWhatsappLinks;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ViewThesisCheck extends ViewRecord
{
    protected static string $resource = ThesisCheckResource::class;

    protected static string $view = 'filament.pemeriksaan.pages.view-thesis-check';

    public const ROMAN = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V'];

    /** @var array<int|string, string> input persentase per bab */
    public array $percents = [];

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->syncPercents();
    }

    public function getTitle(): string
    {
        $check = $this->getRecord();

        return 'Pemeriksaan '.$check->kind->label().' — '.($check->student?->name ?? '-');
    }

    public function getHeading(): string
    {
        return $this->getTitle();
    }

    /** Petugas yang ditugaskan, ronde terbuka. Pemeriksaan ulang di server dilakukan oleh service. */
    public function canReview(): bool
    {
        $check = $this->getRecord();
        $round = $check->latestRound()->first();

        return $check->assignee_id !== null
            && $check->assignee_id === auth()->id()
            && in_array($check->status, [ThesisCheckStatus::Submitted, ThesisCheckStatus::InReview], true)
            && $round !== null && $round->decision === null;
    }

    /** Tautan WA permintaan revisi; hanya untuk petugas yang ditugaskan, ronde terakhir meminta revisi. */
    public function revisionShareUrl(): ?string
    {
        $check = $this->getRecord();
        $round = $check->latestRound()->first();
        if ($check->assignee_id === null || $check->assignee_id !== auth()->id()
            || $check->status !== ThesisCheckStatus::NeedsRevision
            || $round === null || $round->decision !== 'revision' || blank($round->revision_token)) {
            return null;
        }

        return ThesisCheckWhatsappLinks::revisionUrl($round);
    }

    public function lastRevisionNotice(): ?\Illuminate\Support\Carbon
    {
        $round = $this->getRecord()->latestRound()->first();

        return $round === null ? null : $this->getRecord()->events()
            ->where('type', 'notified')->where('note', 'revisi')->where('round_id', $round->id)
            ->latest('id')->first()?->created_at;
    }

    /** Dipanggil saat tombol WA ditekan (tab dibuka oleh tautan itu sendiri); hanya mencatat. */
    public function notifyRevision(): void
    {
        $this->run(function (): void {
            app(ThesisCheckNotifier::class)->record($this->getRecord(), auth()->user(), 'revisi');
        }, 'Pemberitahuan revisi dicatat.');
    }

    /** @return array{ok: bool, reasons: list<string>} */
    public function verdict(): array
    {
        return app(ThesisCheckReviewer::class)->canDeclareMet($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('requestRevision')
                ->label('Minta revisi')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('warning')
                ->visible(fn (): bool => $this->canReview())
                ->modalHeading('Minta revisi berkas')
                ->modalSubmitActionLabel('Kirim permintaan revisi')
                ->form([
                    Forms\Components\Repeater::make('items')
                        ->label('Berkas yang perlu direvisi')
                        ->minItems(1)
                        ->addActionLabel('Tambah berkas')
                        ->schema([
                            Forms\Components\Select::make('code')->label('Berkas')->required()
                                ->options(fn (): array => ThesisCheckCatalog::requirements($this->getRecord()->kind)),
                            Forms\Components\Textarea::make('note')->label('Catatan')->rows(2)->required(),
                        ])
                        ->columns(['default' => 1, 'md' => 2]),
                ])
                ->action(function (array $data): void {
                    $items = [];
                    foreach ($data['items'] ?? [] as $row) {
                        $items[(string) ($row['code'] ?? '')] = (string) ($row['note'] ?? '');
                    }
                    $this->run(function () use ($items): void {
                        app(ThesisCheckReviewer::class)->requestRevision($this->getRecord(), auth()->user(), $items);
                    }, 'Permintaan revisi dikirim.');
                }),
            Action::make('declareMet')
                ->label(fn (): string => $this->getRecord()->kind === ThesisCheckKind::Similarity ? 'Nyatakan memenuhi' : 'Nyatakan sah')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->visible(fn (): bool => $this->canReview())
                ->disabled(fn (): bool => ! $this->verdict()['ok'])
                ->tooltip(fn (): ?string => $this->verdict()['ok'] ? null : implode('; ', $this->verdict()['reasons']))
                ->requiresConfirmation()
                ->modalHeading('Nyatakan pemeriksaan terpenuhi?')
                ->action(function (): void {
                    $this->run(function (): void {
                        app(ThesisCheckReviewer::class)->declareMet($this->getRecord(), auth()->user());
                    }, 'Pemeriksaan dinyatakan terpenuhi.');
                }),
        ];
    }

    public function previewAction(): Action
    {
        return Action::make('preview')
            ->label('Pratinjau')
            ->modalHeading(fn (array $arguments): string => $this->fileLabel((string) ($arguments['code'] ?? '')))
            ->modalContent(fn (array $arguments) => view('filament.pemeriksaan.partials.preview-frame', [
                'src' => ($entry = $this->resolveFile($arguments['round'] ?? null, (string) ($arguments['code'] ?? ''))) !== null
                    ? DriveLinks::preview($entry['drive_file_id'])
                    : null,
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->modalWidth('5xl')
            ->action(fn () => null);
    }

    public function uploadResultAction(): Action
    {
        return Action::make('uploadResult')
            ->label('Unggah hasil Turnitin')
            ->visible(fn (): bool => $this->canReview())
            ->modalHeading(fn (array $arguments): string => 'Unggah hasil Turnitin Bab '.(self::ROMAN[(int) ($arguments['chapter'] ?? 0)] ?? ''))
            ->modalSubmitActionLabel('Unggah')
            ->form([
                Forms\Components\FileUpload::make('file')
                    ->label('Berkas hasil (PDF)')
                    ->acceptedFileTypes(['application/pdf'])
                    ->maxSize((int) config('thesis_checks.max_file_kb'))
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (array $data, array $arguments): void {
                $file = $data['file'] ?? null;
                if (! $file instanceof TemporaryUploadedFile) {
                    Notification::make()->danger()->title('Berkas hasil wajib diunggah.')->send();

                    return;
                }
                $this->run(function () use ($file, $arguments): void {
                    app(ThesisCheckReviewer::class)->uploadChapterResult(
                        $this->getRecord(),
                        (int) ($arguments['chapter'] ?? 0),
                        ['path' => $file->getRealPath(), 'name' => $file->getClientOriginalName()],
                        auth()->user(),
                    );
                }, 'Hasil Turnitin diunggah.');
            });
    }

    public function savePercentage(int $chapter): void
    {
        $raw = trim(str_replace(',', '.', (string) ($this->percents[$chapter] ?? '')));
        if ($raw === '' || ! is_numeric($raw)) {
            Notification::make()->danger()->title('Persentase harus berupa angka.')->send();

            return;
        }

        $this->run(function () use ($chapter, $raw): void {
            app(ThesisCheckReviewer::class)->setPercentage($this->getRecord(), $chapter, (float) $raw, auth()->user());
        }, 'Persentase Bab '.(self::ROMAN[$chapter] ?? $chapter).' disimpan.');
    }

    /** Jalankan aksi service; pelanggaran aturan menjadi notifikasi, bukan galat. */
    private function run(callable $callback, string $success): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Tidak dapat diproses')
                ->body(collect($e->errors())->flatten()->implode(' '))->send();

            return;
        }

        Notification::make()->success()->title($success)->send();
        $this->record->refresh();
        $this->syncPercents();
    }

    private function syncPercents(): void
    {
        $this->percents = [];
        foreach ($this->getRecord()->effectivePercentages() as $k => $value) {
            $this->percents[$k] = rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',');
        }
    }

    /** @return array{url: string, drive_file_id: string, uploaded_at: string}|null */
    private function resolveFile(mixed $roundId, string $code): ?array
    {
        $round = $this->getRecord()->rounds()->whereKey((int) $roundId)->first();
        $entry = ($round?->files ?? [])[$code] ?? null;

        return is_array($entry) && filled($entry['drive_file_id'] ?? null) ? $entry : null;
    }

    /** @return array<string, string> kode => label, termasuk berkas hasil Turnitin */
    public function labels(): array
    {
        $labels = ThesisCheckCatalog::requirements($this->getRecord()->kind);
        foreach (self::ROMAN as $k => $roman) {
            $labels[ThesisCheckCatalog::resultCode($k)] = 'Hasil Turnitin Bab '.$roman;
        }

        return $labels;
    }

    public function fileLabel(string $code): string
    {
        return $this->labels()[$code] ?? $code;
    }

    /** @return array{0: ?string, 1: ?string} */
    public function guides(): array
    {
        $studentId = $this->getRecord()->user_id;
        $registration = ExamRegistration::query()->where('user_id', $studentId)->with(['guide1', 'guide2'])->latest('id')->first();
        if ($registration && ($registration->guide1 || $registration->guide2)) {
            return [$registration->guide1?->name, $registration->guide2?->name];
        }
        $guide = GuideExaminer::query()->where('user_id', $studentId)->with(['guide1', 'guide2'])->latest('id')->first();

        return [$guide?->guide1?->name, $guide?->guide2?->name];
    }

    public function generation(): int
    {
        return StudentGeneration::fromUsername($this->getRecord()->student?->username);
    }

    /** @return list<ThesisCheckRound> terbaru dahulu */
    public function rounds(): array
    {
        return $this->getRecord()->rounds()->orderByDesc('round')->get()->all();
    }

    /** @return list<array<string, mixed>> */
    public function chapterRows(): array
    {
        $check = $this->getRecord();
        $percentages = $check->effectivePercentages();
        $rows = [];
        foreach (self::ROMAN as $k => $roman) {
            $value = $percentages[$k] ?? null;
            $threshold = ThesisCheckCatalog::threshold($k);
            $rows[] = [
                'k' => $k,
                'label' => 'Bab '.$roman,
                'student' => $this->located('bab_'.$k),
                'result' => $this->located(ThesisCheckCatalog::resultCode($k)),
                'value' => $value,
                'threshold' => $threshold,
                'pass' => $value === null ? null : $value <= $threshold,
            ];
        }

        return $rows;
    }

    /** Berkas terbaru dengan kode itu beserta ID ronde pemiliknya. @return array{round: int, entry: array}|null */
    public function located(string $code): ?array
    {
        foreach ($this->getRecord()->rounds()->orderByDesc('round')->get() as $round) {
            $entry = ($round->files ?? [])[$code] ?? null;
            if ($entry !== null) {
                return ['round' => $round->id, 'entry' => $entry, 'code' => $code];
            }
        }

        return null;
    }

    public function events()
    {
        return $this->getRecord()->events()->with('actor')->orderByDesc('id')->get();
    }
}
