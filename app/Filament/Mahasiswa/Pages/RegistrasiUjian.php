<?php

namespace App\Filament\Mahasiswa\Pages;

use App\Filament\Concerns\AuthorizesMahasiswaPanelAccess;
use App\Models\ExamApplication;
use App\Models\ExamType;
use App\Services\Examination\ExamRegistrationSubmitter;
use App\Support\ExamRequirementCatalog;
use App\Support\UserPhone;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

class RegistrasiUjian extends Page implements HasForms
{
    use AuthorizesMahasiswaPanelAccess;
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationLabel = 'Daftar Ujian';

    protected static ?string $title = 'Pendaftaran Ujian';

    protected static ?string $slug = 'registrasi-ujian';

    protected static string $view = 'filament.mahasiswa.pages.registrasi-ujian';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $user = auth()->user();
        $last = ExamApplication::query()->where('user_id', $user->id)->latest('id')->first();

        $this->form->fill([
            'title' => $last?->title,
            'ipk' => $last?->ipk,
            'phone' => $user->phone,
        ]);
    }

    protected static function mahasiswaAccessPermission(): string
    {
        return 'create exam registration';
    }

    public static function getUrl(array $parameters = [], bool $isAbsolute = true, ?string $panel = null, ?\Illuminate\Database\Eloquent\Model $tenant = null): string
    {
        return parent::getUrl($parameters, $isAbsolute, $panel ?? 'mahasiswa', $tenant);
    }

    /**
     * Hanya jenis ujian aktif yang punya daftar berkas persyaratan di katalog.
     *
     * @return array<int, string>
     */
    public function examTypeOptions(): array
    {
        return ExamType::query()
            ->where('active', true)
            ->whereIn('code', ExamRequirementCatalog::examTypeCodes())
            ->orderBy('id')
            ->pluck('name', 'id')
            ->all();
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Forms\Components\Section::make('Data ujian')
                    ->schema([
                        Forms\Components\Select::make('exam_type_id')
                            ->label('Jenis ujian')
                            ->options(fn (): array => $this->examTypeOptions())
                            ->required()
                            ->live(),
                        Forms\Components\TextInput::make('ipk')
                            ->label('IPK')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(4)
                            ->step(0.01)
                            ->required(),
                        Forms\Components\TextInput::make('phone')
                            ->label('No. HP (WhatsApp)')
                            ->helperText('Contoh: 081234567890')
                            ->tel()
                            ->required()
                            ->rule(fn () => function (string $attribute, $value, \Closure $fail): void {
                                if (! UserPhone::isValid(UserPhone::normalize($value))) {
                                    $fail('Nomor HP tidak valid.');
                                }
                            }),
                        Forms\Components\Textarea::make('title')
                            ->label('Judul proposal / skripsi')
                            ->rows(3)
                            ->required()
                            ->columnSpanFull(),
                    ])
                    ->columns(['default' => 1, 'md' => 3]),

                Forms\Components\Section::make('Berkas persyaratan (PDF, maks. 10 MB)')
                    ->schema($this->fileFields())
                    ->visible(fn (Forms\Get $get): bool => filled($get('exam_type_id')))
                    ->columns(['default' => 1, 'md' => 2]),
            ]);
    }

    /**
     * Satu isian berkas per persyaratan; hanya yang sesuai jenis ujian terpilih yang tampil.
     *
     * @return array<int, Forms\Components\FileUpload>
     */
    protected function fileFields(): array
    {
        $fields = [];

        foreach ($this->examTypeOptions() as $typeId => $typeName) {
            $typeCode = ExamType::query()->whereKey($typeId)->value('code');

            foreach (ExamRequirementCatalog::for($typeCode) as $code => $label) {
                $fields[] = Forms\Components\FileUpload::make('files.'.$typeCode.'.'.$code)
                    ->label($label)
                    ->acceptedFileTypes(['application/pdf'])
                    ->maxSize(10240)
                    ->storeFiles(false)
                    ->visible(fn (Forms\Get $get): bool => (int) $get('exam_type_id') === (int) $typeId)
                    ->required(fn (Forms\Get $get): bool => (int) $get('exam_type_id') === (int) $typeId);
            }
        }

        return $fields;
    }

    public function register(ExamRegistrationSubmitter $submitter): void
    {
        $state = $this->form->getState();
        $user = auth()->user();
        $type = ExamType::query()->findOrFail($state['exam_type_id']);

        $files = [];
        foreach ($state['files'][$type->code] ?? [] as $requirementCode => $file) {
            $file = is_array($file) ? (reset($file) ?: null) : $file;

            if ($file instanceof TemporaryUploadedFile) {
                $files[$requirementCode] = $file->getRealPath();
            }
        }

        try {
            $submitter->submit($user, $type, [
                'title' => $state['title'],
                'ipk' => $state['ipk'],
            ], $files);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Pendaftaran belum bisa disimpan')
                ->body(collect($e->errors())->flatten()->implode(' '))->send();

            return;
        } catch (Throwable $e) {
            report($e);
            Notification::make()->danger()->title('Pendaftaran gagal')
                ->body($e->getMessage().' Tidak ada data yang tersimpan, silakan coba lagi.')->send();

            return;
        }

        $user->update(['phone' => UserPhone::normalize($state['phone'])]);

        Notification::make()->success()->title('Pendaftaran ujian diterima')
            ->body('Berkas sudah tersimpan. Tunggu jadwal dari DBS.')->send();

        $this->form->fill(['title' => $state['title'], 'ipk' => $state['ipk'], 'phone' => $state['phone']]);
    }
}
