<?php

use Illuminate\Support\Facades\Event;
use Modules\Identity\Contracts\Accounts;
use Modules\Identity\Models\User;
use Modules\Media\Contracts\Photos;
use Modules\Organisers\Models\Organiser;
use Modules\Reports\Actions\ResolveReport;
use Modules\Reports\Models\Report;
use Modules\Reviews\Models\Review;
use Modules\Shared\Events\NoticeIssued;
use Modules\Spots\Factories\SpotFactory;
use Modules\Spots\Models\Spot;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    fakeReviewDisks();
    SpotFactory::new()->create(['id' => 'ain-draham']);
});

function fileReport($test, $user, array $body)
{
    return $test->withToken(tokenFor($user))->postJson('/api/v1/reports', $body);
}

it('files a report for each target type', function () {
    [$trip, [$camper, $other]] = finishedTripWith($this, 2);
    $hash = uploadReviewPhoto($this, $other, $trip);
    $reviewId = approvedReview($this, $other, $trip, 4, 5, 'Fine', [$hash]);

    fileReport($this, $camper, ['targetType' => 'user', 'targetId' => $other->id, 'reason' => 'harassment', 'note' => 'At the fire'])->assertCreated()->assertJsonPath('status', 'open');
    fileReport($this, $camper, ['targetType' => 'trip', 'targetId' => $trip->id, 'reason' => 'not_as_described'])->assertCreated();
    fileReport($this, $camper, ['targetType' => 'review', 'targetId' => $reviewId, 'reason' => 'personal_info'])->assertCreated();
    fileReport($this, $camper, ['targetType' => 'photo', 'targetId' => "{$reviewId}:{$hash}", 'reason' => 'no_consent'])->assertCreated();
    fileReport($this, $camper, ['targetType' => 'place', 'targetId' => 'spot:ain-draham', 'reason' => 'closed'])->assertCreated();

    expect(Report::query()->count())->toBe(5);
    fileReport($this, $camper, ['targetType' => 'place', 'targetId' => 'spot:nowhere', 'reason' => 'closed'])->assertNotFound();
    fileReport($this, $camper, ['targetType' => 'user', 'targetId' => $camper->id, 'reason' => 'other'])->assertStatus(422);
});

it('refuses a reason that does not belong to the target', function () {
    [$trip, [$camper]] = finishedTripWith($this);

    fileReport($this, $camper, ['targetType' => 'trip', 'targetId' => $trip->id, 'reason' => 'harassment'])
        ->assertStatus(422)->assertJsonPath('code', 'validation');
});

it('returns the open report on a second try', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    $first = fileReport($this, $camper, ['targetType' => 'trip', 'targetId' => $trip->id, 'reason' => 'unsafe'])->assertCreated()->json('id');

    fileReport($this, $camper, ['targetType' => 'trip', 'targetId' => $trip->id, 'reason' => 'other'])->assertOk()->assertJsonPath('id', $first);
    expect(Report::query()->count())->toBe(1);
});

it('never tells the reporter the outcome', function () {
    [$trip, [$camper, $other]] = finishedTripWith($this, 2);
    $id = fileReport($this, $camper, ['targetType' => 'user', 'targetId' => $other->id, 'reason' => 'behaviour'])->json('id');
    $mine = fn () => $this->withToken(tokenFor($camper))->getJson("/api/v1/me/reports?targetType=user&targetId={$other->id}");

    $mine()->assertOk()->assertExactJson(['status' => 'open']);
    app(ResolveReport::class)(Report::query()->find($id), 'warned', 'admin-1', 'Keep it friendly.');
    $mine()->assertOk()->assertExactJson(['status' => 'closed']);
    $this->withToken(tokenFor($other))->getJson("/api/v1/me/reports?targetType=user&targetId={$camper->id}")->assertNotFound();
});

it('warns with a notice and a push', function () {
    Event::fake([NoticeIssued::class]);
    [$trip, [$camper]] = finishedTripWith($this);
    $id = fileReport($this, $camper, ['targetType' => 'trip', 'targetId' => $trip->id, 'reason' => 'unsafe'])->json('id');

    app(ResolveReport::class)(Report::query()->find($id), 'warned', 'admin-1', 'Bring a first-aid kit.');

    $notices = $this->withToken(tokenFor(User::find($trip->organiser_id)))->getJson('/api/v1/me/notices')->assertOk()->json();
    expect($notices)->toHaveCount(1)->and($notices[0]['body'])->toBe('Bring a first-aid kit.');
    Event::assertDispatched(NoticeIssued::class, fn (NoticeIssued $e) => $e->userId === $trip->organiser_id && $e->noticeId === $notices[0]['id']);
    expect(Report::query()->find($id))->status->toBe('closed')->outcome->toBe('warned')->resolved_by->toBe('admin-1');
});

it('removes a reported review', function () {
    [$trip, [$camper, $other]] = finishedTripWith($this, 2);
    $reviewId = approvedReview($this, $other, $trip, 1, null, 'Personal number here');
    $id = fileReport($this, $camper, ['targetType' => 'review', 'targetId' => $reviewId, 'reason' => 'personal_info'])->json('id');

    app(ResolveReport::class)(Report::query()->find($id), 'removed', 'admin-1');

    expect(Review::query()->find($reviewId)->removed_at)->not->toBeNull();
});

it('bans a reported person', function () {
    [$trip, [$camper, $other]] = finishedTripWith($this, 2);
    $id = fileReport($this, $camper, ['targetType' => 'user', 'targetId' => $other->id, 'reason' => 'harassment'])->json('id');

    app(ResolveReport::class)(Report::query()->find($id), 'banned', 'admin-1', banReason: 'Harassment at camp');

    expect(app(Accounts::class)->isBanned($other->id))->toBeTrue();
});

it('refuses an outcome that does not fit the target', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    $id = fileReport($this, $camper, ['targetType' => 'place', 'targetId' => 'spot:ain-draham', 'reason' => 'closed'])->json('id');

    expect(fn () => app(ResolveReport::class)(Report::query()->find($id), 'banned', 'admin-1', banReason: 'x'))->toThrow(InvalidArgumentException::class);
});

it('resolves a place report without touching the place', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    $id = fileReport($this, $camper, ['targetType' => 'place', 'targetId' => 'spot:ain-draham', 'reason' => 'wrong_info'])->json('id');
    $before = Spot::query()->find('ain-draham')->updated_at;

    app(ResolveReport::class)(Report::query()->find($id), 'resolved', 'admin-1');

    expect(Report::query()->find($id)->outcome)->toBe('resolved')
        ->and(Spot::query()->find('ain-draham')->updated_at->equalTo($before))->toBeTrue();
});

it('never changes cancellation counters', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    Organiser::query()->updateOrCreate(['user_id' => $trip->organiser_id], []);
    $id = fileReport($this, $camper, ['targetType' => 'user', 'targetId' => $trip->organiser_id, 'reason' => 'no_show'])->json('id');

    app(ResolveReport::class)(Report::query()->find($id), 'warned', 'admin-1', 'Show up.');

    expect(Organiser::query()->find($trip->organiser_id))->cancelled_trips->toBe(0)->cancelled_campers->toBe(0);
});

it('takes a false alarm as a reason to report a person', function () {
    expect(config('reports.reasons.user'))->toContain('false_alarm');
});

it('removes a reported profile photo without banning the person', function () {
    [$trip, [$camper, $other]] = finishedTripWith($this, 2);
    $id = fileReport($this, $camper, ['targetType' => 'user', 'targetId' => $other->id, 'reason' => 'inappropriate_photo'])->assertCreated()->json('id');
    $this->mock(Photos::class)->shouldReceive('forget')->once()->with($other->id);

    app(ResolveReport::class)(Report::query()->find($id), 'removed', 'admin-1');

    expect(Report::query()->find($id)->outcome)->toBe('removed')
        ->and($other->fresh()->banned_at)->toBeNull();
});
