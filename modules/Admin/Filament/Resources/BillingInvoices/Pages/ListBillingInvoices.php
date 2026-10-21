<?php

namespace Modules\Admin\Filament\Resources\BillingInvoices\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Admin\Filament\Resources\BillingInvoices\BillingInvoiceResource;

final class ListBillingInvoices extends ListRecords
{
    protected static string $resource = BillingInvoiceResource::class;
}
