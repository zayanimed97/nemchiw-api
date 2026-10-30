<?php

namespace Modules\Admin\Filament\Resources\SafetyMessages\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Admin\Filament\Resources\SafetyMessages\SafetyMessageResource;

final class ListSafetyMessages extends ListRecords
{
    protected static string $resource = SafetyMessageResource::class;
}
