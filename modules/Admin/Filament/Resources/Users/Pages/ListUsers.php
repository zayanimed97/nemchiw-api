<?php

namespace Modules\Admin\Filament\Resources\Users\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Admin\Filament\Resources\Users\UserResource;

final class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;
}
