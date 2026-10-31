<?php

namespace App\Filament\Resources\PlantIcons\Pages;

use App\Filament\Resources\PlantIcons\PlantIconResource;
use Filament\Resources\Pages\ListRecords;

class ListPlantIcons extends ListRecords
{
    protected static string $resource = PlantIconResource::class;

    public function getSubheading(): ?string
    {
        return 'Shared AI drawings. The mobile app also shows plant photos and descriptions from Wikimedia/Wikipedia; those are separate lookup results and are not redrawn here.';
    }
}
