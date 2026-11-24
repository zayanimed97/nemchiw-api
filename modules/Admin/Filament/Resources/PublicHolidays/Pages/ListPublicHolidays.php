<?php

namespace Modules\Admin\Filament\Resources\PublicHolidays\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Admin\Filament\Resources\PublicHolidays\PublicHolidayResource;

final class ListPublicHolidays extends ListRecords
{
    protected static string $resource = PublicHolidayResource::class;
}
