<?php

namespace App\Filament\Resources\InstructorEarningResource\Pages;

use App\Filament\Resources\InstructorEarningResource;
use App\Filament\Widgets\EarningsStatsWidget;
use Filament\Resources\Pages\ListRecords;

class ListInstructorEarnings extends ListRecords
{
    protected static string $resource = InstructorEarningResource::class;

    protected function getHeaderWidgets(): array
    {
        return [
            EarningsStatsWidget::class,
        ];
    }
}
