<?php

use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\Admin\Filament\Resources\Reports\Pages\ListReports;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminAction;
use Modules\Admin\Reports\ReportContext;
use Modules\Chat\Models\Conversation;
use Modules\Chat\Models\Message;
use Modules\Reports\Models\Notice;
use Modules\Reports\Models\Report;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(function () {
    $this->admin = Admin::factory()->create();
    $this->actingAs($this->admin, 'admin');
});

function openReport(string $type, string $targetId, string $reporterId, string $reason = 'other'): Report
{
    return Report::query()->create(['reporter_id' => $reporterId, 'target_type' => $type, 'target_id' => $targetId, 'reason' => $reason, 'status' => 'open']);
}

it('shows only the outcomes that fit the target', function () {
    $amira = tripReady();
    $user = openReport('user', tripReady()->id, $amira->id, 'harassment');
    $place = openReport('place', 'spot:ain-draham', $amira->id, 'closed');

    Livewire::test(ListReports::class)
        ->assertCanSeeTableRecords([$user, $place])
        ->assertActionVisible(TestAction::make('ban')->table($user))
        ->assertActionHidden(TestAction::make('resolve')->table($user))
        ->assertActionVisible(TestAction::make('remove')->table($user))
        ->assertActionHidden(TestAction::make('ban')->table($place))
        ->assertActionVisible(TestAction::make('resolve')->table($place));
});

it('warns from the report', function () {
    $target = tripReady();
    $report = openReport('user', $target->id, tripReady()->id, 'behaviour');

    Livewire::test(ListReports::class)
        ->callAction(TestAction::make('warn')->table($report), data: ['message' => 'Keep it friendly at camp.']);

    expect($report->fresh()->outcome)->toBe('warned')
        ->and(Notice::query()->where('user_id', $target->id)->value('body'))->toBe('Keep it friendly at camp.')
        ->and(AdminAction::query()->where('action', 'report.warned')->where('target_id', $report->id)->exists())->toBeTrue();
});

it('shows the chat between the reporter and the person reported', function () {
    $request = TripRequestFactory::new()->accepted()->create();
    $conversation = Conversation::query()->create([
        'request_id' => $request->id, 'trip_id' => $request->trip_id, 'camper_id' => $request->leader_id,
        'organiser_id' => $request->trip->organiser_id, 'trip_title' => 'Cork oaks', 'trip_kind' => 'camping', 'trip_starts_at' => now(),
    ]);
    Message::query()->create(['conversation_id' => $conversation->id, 'sender_id' => $request->trip->organiser_id, 'kind' => 'text', 'body' => 'Pay me double']);
    $report = openReport('user', $request->trip->organiser_id, $request->leader_id, 'behaviour');

    $context = app(ReportContext::class)->for($report);

    expect(array_column($context['messages'], 'body'))->toBe(['Pay me double'])
        ->and($context['earlier'])->toBe(0);
});
