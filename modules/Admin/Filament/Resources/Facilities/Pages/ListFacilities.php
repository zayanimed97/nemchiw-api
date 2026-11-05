<?php

namespace Modules\Admin\Filament\Resources\Facilities\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Admin\Filament\Resources\Facilities\FacilityResource;

final class ListFacilities extends ListRecords
{
    protected static string $resource = FacilityResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
