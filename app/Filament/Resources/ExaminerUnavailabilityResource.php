<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ExaminerUnavailabilityResource\Pages;
use App\Models\ExaminerUnavailability;
use App\Models\User;
use App\Support\ExamSlots;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ExaminerUnavailabilityResource extends Resource
{
    protected static ?string $model = ExaminerUnavailability::class;

    protected static ?string $navigationGroup = 'Manajemen Ujian';

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $modelLabel = 'Pengajuan Tidak Menguji';

    protected static ?string $pluralModelLabel = 'Pengajuan Tidak Menguji';

    protected static ?int $navigationSort = 6;

    private const TIMEZONE = 'Asia/Jakarta';

    private static function isDosenPanel(): bool
    {
        return filament()->getCurrentPanel()?->getId() === 'dosen';
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return match (filament()->getCurrentPanel()?->getId()) {
            'dosen' => $user->can('manage exam unavailability'),
            'dbs' => $user->can('access exam/schedule-planner'),
            'admin' => $user->hasRole('admin') || $user->can('access exam/schedule-planner'),
            default => false,
        };
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny()
            && $record->date !== null
            && $record->date->toDateString() >= now(self::TIMEZONE)->toDateString()
            && (! static::isDosenPanel() || $record->user_id === auth()->id());
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        if (static::isDosenPanel()) {
            $query->where('user_id', auth()->id());
        }

        return $query;
    }

    public static function form(Form $form): Form
    {
        $slots = collect(ExamSlots::all())->map(fn (array $slot) => $slot['label'])->all();

        return $form->schema([
            Forms\Components\Select::make('user_id')
                ->label('Dosen')
                ->options(fn () => User::role('dosen')->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->required()
                ->visible(fn () => ! static::isDosenPanel()),
            Forms\Components\DatePicker::make('date')
                ->label('Tanggal')
                ->required()
                ->native(false)
                ->minDate(fn () => now(self::TIMEZONE)->startOfDay())
                ->rule(fn () => 'after_or_equal:'.now(self::TIMEZONE)->toDateString()),
            Forms\Components\Select::make('slot_from')
                ->label('Slot awal')
                ->options($slots)
                ->placeholder('Sehari penuh')
                ->live()
                ->requiredWith('slot_to'),
            Forms\Components\Select::make('slot_to')
                ->label('Slot akhir')
                ->options($slots)
                ->placeholder('Sehari penuh')
                ->live()
                ->requiredWith('slot_from')
                ->rule(fn (Forms\Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                    $from = $get('slot_from');

                    if (filled($from) && filled($value) && (int) $value < (int) $from) {
                        $fail('Slot akhir tidak boleh sebelum slot awal.');
                    }
                }),
            Forms\Components\Textarea::make('note')
                ->label('Catatan')
                ->maxLength(500)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('user.name')
                    ->label('Dosen')
                    ->searchable()
                    ->visible(fn () => ! static::isDosenPanel()),
                Tables\Columns\TextColumn::make('date')->label('Tanggal')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('slot_from')
                    ->label('Waktu')
                    ->state(function (ExaminerUnavailability $record): string {
                        if ($record->slot_from === null) {
                            return 'Sehari penuh';
                        }

                        $to = $record->slot_to ?? $record->slot_from;

                        return ExamSlots::label((int) $record->slot_from).($to > $record->slot_from ? ' s.d. '.ExamSlots::label((int) $to) : '');
                    }),
                Tables\Columns\TextColumn::make('note')->label('Catatan')->limit(60),
            ])
            ->actions([
                Tables\Actions\DeleteAction::make()->iconButton(),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExaminerUnavailabilities::route('/'),
            'create' => Pages\CreateExaminerUnavailability::route('/create'),
        ];
    }
}
