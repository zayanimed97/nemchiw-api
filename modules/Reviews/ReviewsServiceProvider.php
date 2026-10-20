<?php

namespace Modules\Reviews;

use Modules\Shared\Providers\ModuleServiceProvider;

class ReviewsServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Reviews';
    }
}
