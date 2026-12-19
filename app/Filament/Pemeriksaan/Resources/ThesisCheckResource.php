<?php

namespace App\Filament\Pemeriksaan\Resources;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Filament\Pemeriksaan\Resources\ThesisCheckResource\Pages;
use App\Models\ThesisCheck;
use App\Support\StudentGeneration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ThesisCheckResource extends Resource
{
    protected static ?string $model = ThesisCheck::class;

    protected static ?string $slug = 'pemeriksaan';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationLabel = 'Pemeriksaan';

    protected static ?string $modelLabel = 'Pemeriksaan';

    protected static ?string $pluralModelLabel = 'Pemeriksaan';

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return (bool) $user?->can('work thesis checks') || (bool) $user?->can('view all thesis checks');
    }

    public static function canView(Model $record): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->can('view all thesis checks') || ($record->assignee_id !== null && $record->assignee_id === $user->id));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** Daftar dipersempit di tabel, bukan di getEloquentQuery(), agar akses langsung ke halaman milik orang lain menghasilkan 403, bukan 404. */
    public static function scopeListQuery(Builder $query): Builder
    {
        $user = auth()->user();

        if ($user?->can('view all thesis checks')) {
            return $query;
        }

        return $query->where('assignee_id', $user?->id ?? 0);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => static::scopeListQuery($query)->with(['student', 'assignee', 'latestRound']))
            ->columns([
                Tables\Columns\TextColumn::make('student.name')->label('Mahasiswa')->searchable()->weight('bold'),
                Tables\Columns\TextColumn::make('student.username')->label('NPM')->searchable(),
                Tables\Columns\TextColumn::make('angkatan')->label('Angkatan')
                    ->state(fn (ThesisCheck $record): int => StudentGeneration::fromUsername($record->student?->username)),
                Tables\Columns\TextColumn::make('kind')->label('Jenis')->badge()
                    ->formatStateUsing(fn (ThesisCheckKind $state): string => $state->label()),
                Tables\Columns\TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (ThesisCheckStatus $state): string => $state->label())
                    ->color(fn (ThesisCheckStatus $state): string => match ($state) {
                        ThesisCheckStatus::Submitted => 'gray',
                        ThesisCheckStatus::InReview => 'info',
                        ThesisCheckStatus::NeedsRevision => 'warning',
                        ThesisCheckStatus::Met, ThesisCheckStatus::LetterIssued => 'success',
                    }),
                Tables\Columns\TextColumn::make('assignee.name')->label('Petugas')->placeholder('Belum ditugaskan'),
                Tables\Columns\TextColumn::make('latestRound.round')->label('Ronde terakhir'),
                Tables\Columns\TextColumn::make('created_at')->label('Tanggal ajuan')->dateTime('d M Y H:i')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('kind')->label('Jenis')
                    ->options(collect(ThesisCheckKind::cases())->mapWithKeys(fn ($k) => [$k->value => $k->label()])->all()),
                Tables\Filters\SelectFilter::make('status')->label('Status')
                    ->options(collect(ThesisCheckStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->label('Buka')->icon('heroicon-o-eye')
                    ->url(fn (ThesisCheck $record): string => static::getUrl('view', ['record' => $record]))
                    ->visible(fn (ThesisCheck $record): bool => static::canView($record)),
            ])
            ->recordUrl(fn (ThesisCheck $record): ?string => static::canView($record) ? static::getUrl('view', ['record' => $record]) : null)
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListThesisChecks::route('/'),
            'view' => Pages\ViewThesisCheck::route('/{record}'),
        ];
    }
}
