<?php

namespace App\Filament\Resources\ExaminerUnavailabilityResource\Pages;

use App\Filament\Resources\ExaminerUnavailabilityResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListExaminerUnavailabilities extends ListRecords
{
    protected static string $resource = ExaminerUnavailabilityResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
