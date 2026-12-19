<?php

namespace App\Filament\Pemeriksaan\Pages;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Filament\Pemeriksaan\Resources\ThesisCheckResource;
use App\Models\ThesisCheck;
use App\Models\User;
use App\Services\Thesis\ThesisCheckAssigner;
use App\Support\StudentGeneration;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

class PenugasanKetua extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-user-plus';

    protected static ?string $navigationGroup = 'Ketua DBS';

    protected static ?string $navigationLabel = 'Penugasan';

    protected static ?string $title = 'Penugasan Pemeriksaan';

    protected static ?string $slug = 'penugasan';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pemeriksaan.pages.penugasan-ketua';

    /** 'belum' = belum ditugaskan, 'berjalan' = sedang berjalan. */
    #[Url]
    public string $tab = 'belum';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view all thesis checks') ?? false;
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'berjalan' ? 'berjalan' : 'belum';
        $this->deselectAllTableRecords();
        $this->resetPage();
    }

    protected function canAssign(): bool
    {
        return auth()->user()?->can('assign thesis checks') ?? false;
    }

    private function isQueue(): bool
    {
        return $this->tab !== 'berjalan';
    }

    protected function getTableQuery(): Builder
    {
        $query = ThesisCheck::query()->with(['student', 'assignee']);

        return $this->isQueue()
            ? $query->where('status', ThesisCheckStatus::Submitted->value)->whereNull('assignee_id')->orderBy('created_at')->orderBy('id')
            : $query->whereNotNull('assignee_id')
                ->whereIn('status', [ThesisCheckStatus::Submitted->value, ThesisCheckStatus::InReview->value, ThesisCheckStatus::NeedsRevision->value])
                ->orderBy('assigned_at')->orderBy('id');
    }

    /** @return array<int, string> id anggota => nama + beban, hanya yang tidak bentrok pada semua tagihan */
    protected function optionsFor(iterable $checks, ?int $excludeId = null): array
    {
        $assigner = app(ThesisCheckAssigner::class);
        $common = null;
        foreach ($checks as $check) {
            $members = $assigner->candidates($check)->reject(fn (User $u) => $u->id === $excludeId)->keyBy('id');
            $common = $common === null ? $members : $common->intersectByKeys($members);
        }

        return ($common ?? collect())
            ->mapWithKeys(fn (User $u) => [$u->id => $u->name.' ('.$u->active_count.' tugas aktif)'])
            ->all();
    }

    private function assigneeSelect(callable $options): Select
    {
        return Select::make('assignee_id')->label('Anggota DBS')->required()->searchable()
            ->options($options)
            ->helperText(fn (Select $component): ?string => $component->getOptions() === [] ? 'Tidak ada anggota yang dapat ditugaskan tanpa bentrok kepentingan.' : null)
            ->rules([fn () => function (string $attribute, $value, \Closure $fail) use ($options) {
                if (! array_key_exists($value, $options())) {
                    $fail('Anggota ini tidak dapat ditugaskan.');
                }
            }]);
    }

    /** @param callable():void $callback */
    private function attempt(callable $callback, string $success): void
    {
        try {
            $callback();
            Notification::make()->success()->title($success)->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Penugasan gagal')
                ->body(collect($e->errors())->flatten()->implode(' '))->send();
        }
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->getTableQuery())
            ->columns([
                Tables\Columns\TextColumn::make('student.name')->label('Mahasiswa')->weight('bold')->searchable(),
                Tables\Columns\TextColumn::make('student.username')->label('NPM')->searchable(),
                Tables\Columns\TextColumn::make('angkatan')->label('Angkatan')->toggleable()
                    ->state(fn (ThesisCheck $r): int => StudentGeneration::fromUsername($r->student?->username)),
                Tables\Columns\TextColumn::make('kind')->label('Jenis')->badge()
                    ->formatStateUsing(fn (ThesisCheckKind $state): string => $state->label()),
                Tables\Columns\TextColumn::make('created_at')->label('Tanggal ajuan')->dateTime('d M Y H:i')->toggleable(),
                Tables\Columns\TextColumn::make('waiting')->label('Hari menunggu')->toggleable()
                    ->state(fn (ThesisCheck $r): string => (int) $r->created_at->diffInDays(now(), true).' hari'),
                Tables\Columns\TextColumn::make('assignee.name')->label('Petugas')->visible(fn (): bool => ! $this->isQueue()),
                Tables\Columns\TextColumn::make('status')->label('Status')->badge()->visible(fn (): bool => ! $this->isQueue())
                    ->formatStateUsing(fn (ThesisCheckStatus $state): string => $state->label()),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('kind')->label('Jenis')
                    ->options(collect(ThesisCheckKind::cases())->mapWithKeys(fn ($k) => [$k->value => $k->label()])->all()),
            ])
            ->actions([
                Tables\Actions\Action::make('assign')->label('Tugaskan')->icon('heroicon-o-user-plus')
                    ->visible(fn (): bool => $this->isQueue() && $this->canAssign())
                    ->modalHeading('Tugaskan pemeriksaan')
                    ->form(fn (ThesisCheck $record): array => [$this->assigneeSelect(fn () => $this->optionsFor([$record]))])
                    ->action(fn (ThesisCheck $record, array $data) => $this->attempt(
                        fn () => app(ThesisCheckAssigner::class)->assign($record, User::findOrFail($data['assignee_id']), auth()->user()),
                        'Pemeriksaan ditugaskan.')),
                Tables\Actions\Action::make('reassign')->label('Pindah petugas')->icon('heroicon-o-arrows-right-left')
                    ->visible(fn (): bool => ! $this->isQueue() && $this->canAssign())
                    ->modalHeading('Pindah petugas')
                    ->form(fn (ThesisCheck $record): array => [$this->assigneeSelect(fn () => $this->optionsFor([$record], $record->assignee_id))])
                    ->action(fn (ThesisCheck $record, array $data) => $this->attempt(
                        fn () => app(ThesisCheckAssigner::class)->assign($record, User::findOrFail($data['assignee_id']), auth()->user()),
                        'Petugas dipindahkan.')),
                Tables\Actions\Action::make('open')->label('Buka')->icon('heroicon-o-eye')
                    ->url(fn (ThesisCheck $record): string => ThesisCheckResource::getUrl('view', ['record' => $record])),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('assignMany')->label('Tugaskan')->icon('heroicon-o-user-plus')
                    ->visible(fn (): bool => $this->isQueue() && $this->canAssign())
                    ->modalHeading('Tugaskan pemeriksaan terpilih')
                    ->form(fn (Collection $records): array => [$this->assigneeSelect(fn () => $this->optionsFor($records))])
                    ->action(function (Collection $records, array $data): void {
                        $this->attempt(
                            fn () => app(ThesisCheckAssigner::class)->assignMany($records, User::findOrFail($data['assignee_id']), auth()->user()),
                            $records->count().' pemeriksaan ditugaskan.');
                        $this->deselectAllTableRecords();
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('Tidak ada pemeriksaan');
    }
}
