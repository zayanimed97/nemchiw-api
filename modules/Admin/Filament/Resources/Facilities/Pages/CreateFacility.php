<?php

namespace Modules\Admin\Filament\Resources\Facilities\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Admin\Filament\Resources\Facilities\FacilityResource;

final class CreateFacility extends CreateRecord
{
    protected static string $resource = FacilityResource::class;
}
