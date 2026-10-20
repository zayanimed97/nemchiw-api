<?php

namespace Modules\Reports;

use Modules\Shared\Providers\ModuleServiceProvider;

class ReportsServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Reports';
    }
}
