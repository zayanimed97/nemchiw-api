<?php

namespace Modules\Admin\Filament\Resources\BillingLines\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Admin\Filament\Resources\BillingLines\BillingLineResource;

final class ListBillingLines extends ListRecords
{
    protected static string $resource = BillingLineResource::class;
}
