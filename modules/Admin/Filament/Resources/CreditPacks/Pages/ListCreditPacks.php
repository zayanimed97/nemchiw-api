<?php

namespace Modules\Admin\Filament\Resources\CreditPacks\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Admin\Filament\Resources\CreditPacks\CreditPackResource;

final class ListCreditPacks extends ListRecords
{
    protected static string $resource = CreditPackResource::class;
}
