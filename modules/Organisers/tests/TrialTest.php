<?php

use Illuminate\Support\Facades\Event;
use Modules\Billing\Contracts\TripCredits;
use Modules\Organisers\Actions\DecideApplication;
use Modules\Organisers\Models\OrganiserApplication;
use Modules\Shared\Events\ApplicationDecided;

function trialApplication(): OrganiserApplication
{
    $user = tripReady();

    return OrganiserApplication::query()->create(['user_id' => $user->id, 'status' => 'submitted', 'name' => 'Rando Nord', 'regions' => ['jendouba'], 'experience_years' => 5, 'public_phone' => '+21671000000']);
}

it('gives 10 credits with the trial, and says so', function () {
    Event::fake([ApplicationDecided::class]);
    $application = trialApplication();

    app(DecideApplication::class)->approve($application, withTrial: true, adminId: 'admin-1');

    expect(app(TripCredits::class)->balance($application->user_id))->toBe(10);
    Event::assertDispatched(ApplicationDecided::class, fn (ApplicationDecided $e) => $e->outcome === 'approved' && $e->trial === true);
});

it('gives nothing without the trial', function () {
    $application = trialApplication();

    app(DecideApplication::class)->approve($application, withTrial: false, adminId: 'admin-1');

    expect(app(TripCredits::class)->balance($application->user_id))->toBe(0);
});

it('gives the trial once per person, even after a revoke and a new approval', function () {
    $application = trialApplication();
    app(DecideApplication::class)->approve($application, withTrial: true, adminId: 'admin-1');
    app(DecideApplication::class)->revoke($application->fresh(), 'Insurance expired');

    app(DecideApplication::class)->approve($application->fresh(), withTrial: true, adminId: 'admin-1');

    expect(app(TripCredits::class)->balance($application->user_id))->toBe(10)
        ->and(app(DecideApplication::class)->trialGiven($application->user_id))->toBeTrue();
});
