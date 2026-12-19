<?php

namespace App\Filament\Resources\ExaminerUnavailabilityResource\Pages;

use App\Filament\Resources\ExaminerUnavailabilityResource;
use Filament\Resources\Pages\CreateRecord;

class CreateExaminerUnavailability extends CreateRecord
{
    protected static string $resource = ExaminerUnavailabilityResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (filament()->getCurrentPanel()?->getId() === 'dosen') {
            $data['user_id'] = auth()->id();
        }

        // Slot awal tanpa slot akhir tidak terjadi (divalidasi); jaga konsistensi sehari penuh.
        if (blank($data['slot_from'] ?? null)) {
            $data['slot_from'] = null;
            $data['slot_to'] = null;
        }

        return $data;
    }
}
