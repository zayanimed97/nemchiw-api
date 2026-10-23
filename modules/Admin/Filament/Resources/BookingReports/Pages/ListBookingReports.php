<?php

namespace Modules\Admin\Filament\Resources\BookingReports\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Admin\Filament\Resources\BookingReports\BookingReportResource;

final class ListBookingReports extends ListRecords
{
    protected static string $resource = BookingReportResource::class;
}
