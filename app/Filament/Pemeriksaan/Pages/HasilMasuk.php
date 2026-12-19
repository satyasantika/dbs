<?php

namespace App\Filament\Pemeriksaan\Pages;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Filament\Pemeriksaan\Resources\ThesisCheckResource;
use App\Models\ThesisCheck;
use App\Services\Thesis\LetterIssuer;
use App\Services\Thesis\ThesisCheckNotifier;
use App\Services\Thesis\ThesisCheckReviewer;
use App\Support\ThesisCheck\PublicationNote;
use App\Support\ThesisCheck\ThesisCheckCatalog;
use App\Support\ThesisCheck\ThesisCheckWhatsappLinks;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

class HasilMasuk extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Ketua DBS';

    protected static ?string $navigationLabel = 'Hasil Masuk';

    protected static ?string $title = 'Hasil Masuk';

    protected static ?string $slug = 'hasil-masuk';

    protected static ?int $navigationSort = 3;

    protected static string $view = 'filament.pemeriksaan.pages.hasil-masuk';

    /** 'menunggu' = status memenuhi, 'terbit' = surat sudah terbit. */
    #[Url]
    public string $tab = 'menunggu';

    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'terbit' ? 'terbit' : 'menunggu';
        $this->resetPage();
    }

    private function isIssuedTab(): bool
    {
        return $this->tab === 'terbit';
    }

    protected function canIssue(): bool
    {
        return auth()->user()?->can('issue thesis letters') ?? false;
    }

    private function issue(ThesisCheck $record): void
    {
        try {
            $letter = app(LetterIssuer::class)->issue($record, auth()->user());
            $notification = Notification::make()->success()->title('Surat terbit: '.$letter->full_number);
            if (Route::has('public.letter')) {
                $notification->actions([
                    NotificationAction::make('view')->label('Buka surat')
                        ->url(route('public.letter', $letter->token), shouldOpenInNewTab: true),
                ]);
            }
            $notification->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Gagal menerbitkan surat')
                ->body(collect($e->errors())->flatten()->implode(' '))->send();
        }
    }

    /** Dipanggil saat tombol WA ditekan (tab dibuka oleh tautan itu sendiri); hanya mencatat. */
    public function recordLetterNotice(int $id): void
    {
        $record = ThesisCheck::query()->where('status', ThesisCheckStatus::LetterIssued->value)->find($id);
        if ($record === null) {
            Notification::make()->danger()->title('Gagal mencatat')->body('Surat belum terbit.')->send();

            return;
        }
        try {
            app(ThesisCheckNotifier::class)->record($record, auth()->user(), 'surat');
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Gagal mencatat')
                ->body(collect($e->errors())->flatten()->implode(' '))->send();
        }
    }

    private function shareUrl(ThesisCheck $record): ?string
    {
        $letter = $record->activeLetter;

        return $letter ? ThesisCheckWhatsappLinks::letterUrl($letter) : null;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view all thesis checks') ?? false;
    }

    protected function canAssign(): bool
    {
        return auth()->user()?->can('assign thesis checks') ?? false;
    }

    public static function summary(ThesisCheck $check): string
    {
        if ($check->kind === ThesisCheckKind::Publication) {
            return PublicationNote::from($check->latestRound?->meta ?? []);
        }

        $parts = [];
        foreach ($check->effectivePercentages() as $chapter => $percent) {
            $parts[] = 'Bab '.self::roman($chapter).' '.self::number($percent).'% (≤'.ThesisCheckCatalog::threshold($chapter).'%)';
        }

        return implode(', ', $parts) ?: '-';
    }

    private static function roman(int $n): string
    {
        return [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V'][$n] ?? (string) $n;
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => ThesisCheck::query()
                ->with(['student', 'assignee', 'latestRound', 'activeLetter.check.student'])
                ->withMax('rounds', 'decided_at')
                ->where('status', ($this->isIssuedTab() ? ThesisCheckStatus::LetterIssued : ThesisCheckStatus::Met)->value)
                ->orderBy('rounds_max_decided_at')->orderBy('id'))
            ->columns([
                Tables\Columns\TextColumn::make('student.name')->label('Mahasiswa')->weight('bold')->searchable(),
                Tables\Columns\TextColumn::make('student.username')->label('NPM')->searchable(),
                Tables\Columns\TextColumn::make('kind')->label('Jenis')->badge()
                    ->formatStateUsing(fn (ThesisCheckKind $state): string => $state->label()),
                Tables\Columns\TextColumn::make('assignee.name')->label('Petugas')->toggleable(),
                Tables\Columns\TextColumn::make('activeLetter.full_number')->label('Nomor surat')
                    ->visible(fn (): bool => $this->isIssuedTab()),
                Tables\Columns\TextColumn::make('lastNotified')->label('Terakhir diberitahu')->toggleable()
                    ->visible(fn (): bool => $this->isIssuedTab())
                    ->state(fn (ThesisCheck $r) => $r->events()->where('type', 'notified')->where('note', 'surat')->latest('id')->first()?->created_at)
                    ->dateTime('d M Y H:i')->placeholder('-'),
                Tables\Columns\TextColumn::make('summary')->label('Ringkasan')->wrap()
                    ->state(fn (ThesisCheck $r): string => self::summary($r)),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->label('Buka')->icon('heroicon-o-eye')
                    ->url(fn (ThesisCheck $record): string => ThesisCheckResource::getUrl('view', ['record' => $record])),
                Tables\Actions\Action::make('issueLetter')->label('Terbitkan surat')->icon('heroicon-o-document-check')
                    ->color('success')
                    ->visible(fn (ThesisCheck $record): bool => $this->canIssue() && $record->status === ThesisCheckStatus::Met)
                    ->requiresConfirmation()
                    ->action(fn (ThesisCheck $record) => $this->issue($record)),
                Tables\Actions\Action::make('reissueLetter')->label('Terbitkan ulang')->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->visible(fn (ThesisCheck $record): bool => $this->canIssue() && $record->status === ThesisCheckStatus::LetterIssued)
                    ->requiresConfirmation()
                    ->modalHeading('Terbitkan ulang surat')
                    ->modalDescription('Surat lama dicabut dan surat baru mendapat nomor berikutnya.')
                    ->action(fn (ThesisCheck $record) => $this->issue($record)),
                Tables\Actions\Action::make('shareWa')->label('Bagikan lewat WA')->icon('heroicon-o-chat-bubble-left-right')
                    ->color('success')
                    ->visible(fn (ThesisCheck $record): bool => $this->canIssue() && $record->status === ThesisCheckStatus::LetterIssued && $this->shareUrl($record) !== null)
                    ->url(fn (ThesisCheck $record): ?string => $this->shareUrl($record), shouldOpenInNewTab: true)
                    ->extraAttributes(fn (ThesisCheck $record): array => ['wire:click' => 'recordLetterNotice('.$record->id.')']),
                Tables\Actions\Action::make('returnToMember')->label('Kembalikan ke anggota')->icon('heroicon-o-arrow-uturn-left')
                    ->color('warning')
                    ->visible(fn (ThesisCheck $record): bool => $this->canAssign() && $record->status === ThesisCheckStatus::Met)
                    ->modalHeading('Kembalikan ke anggota')
                    ->form([Textarea::make('note')->label('Catatan')->required()->rows(3)])
                    ->action(function (ThesisCheck $record, array $data): void {
                        try {
                            app(ThesisCheckReviewer::class)->returnToMember($record, auth()->user(), (string) $data['note']);
                            Notification::make()->success()->title('Dikembalikan ke anggota.')->send();
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Gagal mengembalikan')
                                ->body(collect($e->errors())->flatten()->implode(' '))->send();
                        }
                    }),
            ])
            ->emptyStateHeading('Belum ada hasil masuk');
    }
}
