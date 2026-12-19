<?php

namespace App\Filament\Mahasiswa\Pages;

use App\Enums\ThesisCheckKind;
use App\Filament\Concerns\AuthorizesMahasiswaPanelAccess;
use App\Models\ThesisCheck;
use App\Services\Thesis\ThesisCheckEligibility;
use App\Services\Thesis\ThesisCheckSubmitter;
use App\Support\ThesisCheck\ThesisCheckCatalog;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

class Tagihan extends Page implements HasForms
{
    use AuthorizesMahasiswaPanelAccess;
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-document-magnifying-glass';

    protected static ?string $navigationLabel = 'Tagihan';

    protected static ?string $title = 'Tagihan';

    protected static ?string $slug = 'tagihan';

    protected static string $view = 'filament.mahasiswa.pages.tagihan';

    /** @var array<string, mixed> */
    public ?array $similarityData = [];

    /** @var array<string, mixed> */
    public ?array $publicationData = [];

    protected static function mahasiswaAccessPermission(): string
    {
        return 'view own thesis checks';
    }

    public static function getUrl(array $parameters = [], bool $isAbsolute = true, ?string $panel = null, ?\Illuminate\Database\Eloquent\Model $tenant = null): string
    {
        return parent::getUrl($parameters, $isAbsolute, $panel ?? 'mahasiswa', $tenant);
    }

    public function mount(): void
    {
        $this->similarityForm->fill();
        $this->publicationForm->fill($this->publicationDefaults());
    }

    protected function getForms(): array
    {
        return ['similarityForm', 'publicationForm'];
    }

    public function similarityForm(Form $form): Form
    {
        return $form
            ->statePath('similarityData')
            ->schema($this->fileFields(ThesisCheckKind::Similarity))
            ->columns(['default' => 1, 'md' => 2]);
    }

    public function publicationForm(Form $form): Form
    {
        return $form
            ->statePath('publicationData')
            ->schema([
                Forms\Components\Section::make('Data publikasi')
                    ->visible(fn (): bool => $this->canSubmit(ThesisCheckKind::Publication))
                    ->schema([
                        Forms\Components\TextInput::make('journal_name')->label('Nama jurnal')->required(),
                        Forms\Components\TextInput::make('journal_url')->label('Tautan jurnal')->url()->required(),
                        Forms\Components\Select::make('sinta_level')->label('Level Sinta')
                            ->options(array_combine(['S1', 'S2', 'S3', 'S4', 'S5', 'S6'], ['S1', 'S2', 'S3', 'S4', 'S5', 'S6']))
                            ->required(),
                        Forms\Components\TextInput::make('year')->label('Tahun terbit')->numeric()->required(),
                        Forms\Components\TextInput::make('volume')->label('Volume')->required(),
                        Forms\Components\TextInput::make('number')->label('Nomor')->required(),
                        Forms\Components\TextInput::make('accreditation_status')->label('Status akreditasi')->required(),
                        Forms\Components\Select::make('evidence_kind')->label('Jenis bukti')
                            ->options(['LoA' => 'LoA (surat penerimaan)', 'Published' => 'Sudah terbit'])
                            ->required(),
                        Forms\Components\Textarea::make('article_title')->label('Judul artikel')->rows(2)->required()->columnSpanFull(),
                    ])
                    ->columns(['default' => 1, 'md' => 2]),
                Forms\Components\Section::make('Berkas')
                    ->visible(fn (): bool => $this->canSubmit(ThesisCheckKind::Publication))
                    ->schema($this->fileFields(ThesisCheckKind::Publication))
                    ->columns(['default' => 1, 'md' => 2]),
            ]);
    }

    /**
     * Satu isian per berkas yang diminta: semua pada pengajuan pertama,
     * hanya yang ditandai petugas pada revisi.
     *
     * @return array<int, Forms\Components\FileUpload>
     */
    protected function fileFields(ThesisCheckKind $kind): array
    {
        if (! $this->canSubmit($kind)) {
            return [];
        }

        $labels = ThesisCheckCatalog::requirements($kind);
        $codes = $this->requestedCodes($kind) ?? array_keys($labels);
        $maxKb = (int) config('thesis_checks.max_file_kb');
        $fields = [];

        foreach ($codes as $code) {
            if (! isset($labels[$code])) {
                continue;
            }

            $fields[] = Forms\Components\FileUpload::make('files.'.$code)
                ->label($labels[$code])
                ->acceptedFileTypes(ThesisCheckCatalog::isWord($code)
                    ? ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/msword']
                    : ['application/pdf'])
                ->maxSize($maxKb)
                ->storeFiles(false)
                ->required();
        }

        return $fields;
    }

    protected function canSubmit(ThesisCheckKind $kind): bool
    {
        return in_array($this->card($kind)['mode'], ['new', 'revision'], true);
    }

    /** Kode berkas yang diminta pada revisi, atau null bila pengajuan pertama. */
    protected function requestedCodes(ThesisCheckKind $kind): ?array
    {
        $round = $this->checkFor($kind)?->latestRound;

        return $round?->decision === 'revision' ? array_keys($round->revision_items ?? []) : null;
    }

    protected function checkFor(ThesisCheckKind $kind): ?ThesisCheck
    {
        return ThesisCheck::query()
            ->with(['latestRound', 'activeLetter'])
            ->where('user_id', auth()->id())
            ->where('kind', $kind->value)
            ->first();
    }

    /** @return array<string, mixed> */
    protected function publicationDefaults(): array
    {
        return (array) $this->checkFor(ThesisCheckKind::Publication)?->latestRound?->meta;
    }

    /**
     * Keadaan kartu untuk tampilan.
     *
     * @return array{kind: ThesisCheckKind, title: string, status: string, mode: string, notes: array<string, string>, labels: array<string, string>, revisionUrl: ?string, letter: ?\App\Models\ClearanceLetter, letterUrl: ?string}
     */
    public function card(ThesisCheckKind $kind): array
    {
        $check = $this->checkFor($kind);
        $round = $check?->latestRound;
        $eligible = app(ThesisCheckEligibility::class)->isEligible(auth()->user());

        $mode = match (true) {
            ! $eligible && $check === null => 'ineligible',
            $check === null => 'new',
            $round?->decision === 'revision' => 'revision',
            default => 'view',
        };

        $letter = $check?->activeLetter;

        return [
            'kind' => $kind,
            'title' => $kind === ThesisCheckKind::Similarity ? 'Similaritas' : 'Publikasi',
            'status' => $check?->status->label() ?? 'Belum diajukan',
            'statusColor' => $check?->status->color() ?? 'gray',
            'mode' => $mode,
            'notes' => $mode === 'revision' ? ($round->revision_items ?? []) : [],
            'labels' => ThesisCheckCatalog::requirements($kind),
            'revisionUrl' => $mode === 'revision' && $round->revision_token && \Illuminate\Support\Facades\Route::has('public.revision')
                ? route('public.revision', $round->revision_token) : null,
            'letter' => $letter,
            'letterUrl' => $letter && \Illuminate\Support\Facades\Route::has('public.letter')
                ? route('public.letter', $letter->token) : null,
        ];
    }

    public function submitSimilarity(ThesisCheckSubmitter $submitter): void
    {
        $this->submit($submitter, ThesisCheckKind::Similarity, $this->similarityForm, 'similarityData');
    }

    public function submitPublication(ThesisCheckSubmitter $submitter): void
    {
        $this->submit($submitter, ThesisCheckKind::Publication, $this->publicationForm, 'publicationData');
    }

    protected function submit(ThesisCheckSubmitter $submitter, ThesisCheckKind $kind, Form $form, string $property): void
    {
        $state = $form->getState();

        $files = [];
        foreach ($state['files'] ?? [] as $code => $file) {
            $file = is_array($file) ? (reset($file) ?: null) : $file;

            if ($file instanceof TemporaryUploadedFile) {
                $files[$code] = ['path' => $file->getRealPath(), 'name' => $file->getClientOriginalName()];
            }
        }
        $meta = collect($state)->except('files')->all();

        try {
            $submitter->submit(auth()->user(), $kind, $meta, $files);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Pengajuan belum bisa disimpan')
                ->body(collect($e->errors())->flatten()->implode(' '))->send();

            return;
        } catch (Throwable $e) {
            report($e);
            Notification::make()->danger()->title('Pengajuan gagal')
                ->body('Tidak ada data yang tersimpan, silakan coba lagi.')->send();

            return;
        }

        Notification::make()->success()->title('Berkas diterima')
            ->body('Tunggu hasil pemeriksaan dari petugas DBS.')->send();

        $this->{$property} = [];
        $kind === ThesisCheckKind::Publication
            ? $this->publicationForm->fill($this->publicationDefaults())
            : $this->similarityForm->fill();
    }
}
