<?php

namespace Modules\Admin\Filament\Resources\Facilities\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Admin\Filament\Resources\Facilities\FacilityResource;

final class EditFacility extends EditRecord
{
    protected static string $resource = FacilityResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
