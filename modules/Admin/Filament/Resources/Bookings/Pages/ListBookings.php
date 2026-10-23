<?php

namespace Modules\Admin\Filament\Resources\Bookings\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Admin\Filament\Resources\Bookings\BookingResource;

final class ListBookings extends ListRecords
{
    protected static string $resource = BookingResource::class;
}
