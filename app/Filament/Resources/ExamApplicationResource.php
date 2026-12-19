<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\AuthorizesDbsPanelAccess;
use App\Filament\Resources\ExamApplicationResource\Pages;
use App\Models\ExamApplication;
use App\Support\ExamRequirementCatalog;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ExamApplicationResource extends Resource
{
    use AuthorizesDbsPanelAccess;

    protected static ?string $model = ExamApplication::class;

    protected static ?string $navigationGroup = 'Manajemen Ujian';

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $modelLabel = 'Berkas Pendaftaran';

    protected static ?string $pluralModelLabel = 'Berkas Pendaftaran';

    protected static ?int $navigationSort = 3;

    protected static function dbsAccessPermission(): string
    {
        return 'access exam/registration/lists';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['student', 'examType']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('student.name')->label('Mahasiswa')->searchable(),
                Tables\Columns\TextColumn::make('student.username')->label('NPM')->searchable(),
                Tables\Columns\TextColumn::make('examType.name')->label('Jenis Ujian'),
                Tables\Columns\TextColumn::make('application_order')->label('Ke-'),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'scheduled' ? 'Terjadwal' : 'Menunggu jadwal')
                    ->color(fn (string $state): string => $state === 'scheduled' ? 'success' : 'warning'),
                Tables\Columns\TextColumn::make('created_at')->label('Didaftarkan')->dateTime('d M Y H:i')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options([
                    'submitted' => 'Menunggu jadwal',
                    'scheduled' => 'Terjadwal',
                ]),
                Tables\Filters\SelectFilter::make('exam_type_id')->label('Jenis Ujian')->relationship('examType', 'name'),
            ])
            ->actions([Tables\Actions\ViewAction::make()->iconButton()])
            ->bulkActions([]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make('Pendaftaran')->schema([
                TextEntry::make('student.name')->label('Mahasiswa'),
                TextEntry::make('student.username')->label('NPM'),
                TextEntry::make('examType.name')->label('Jenis Ujian'),
                TextEntry::make('ipk')->label('IPK'),
                TextEntry::make('title')->label('Judul')->columnSpanFull(),
            ])->columns(2),
            Section::make('Berkas')->schema(fn (?ExamApplication $record): array => collect(
                ExamRequirementCatalog::for($record?->examType?->code)
            )->map(fn (string $label, string $code) => TextEntry::make('files.'.$code.'.url')
                ->label($label)
                ->placeholder('Belum ada')
                ->url(fn (ExamApplication $r): ?string => $r->files[$code]['url'] ?? null, shouldOpenInNewTab: true)
            )->values()->all())->columns(2),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExamApplications::route('/'),
            'view' => Pages\ViewExamApplication::route('/{record}'),
        ];
    }
}
