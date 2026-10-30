<?php

use Livewire\Livewire;
use Modules\Admin\Filament\Resources\SafetyMessages\Pages\ListSafetyMessages;
use Modules\Admin\Models\Admin;
use Modules\Safety\Models\SafetyMessage;

it('lists the safety messages, read-only', function () {
    $message = SafetyMessage::record('+21698000000', 'out', 'Update on Amira', 'update', 'ar');
    $this->actingAs(Admin::factory()->create(), 'admin');

    Livewire::test(ListSafetyMessages::class)->assertCanSeeTableRecords([$message]);
});
