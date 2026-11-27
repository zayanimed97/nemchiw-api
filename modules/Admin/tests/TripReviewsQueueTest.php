<?php

use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\Admin\Filament\Pages\TripReviewsQueue;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminAction;
use Modules\Reviews\Models\Review;
use Modules\Spots\Factories\SpotFactory;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    fakeReviewDisks();
    SpotFactory::new()->create(['id' => 'ain-draham']);
    $this->admin = Admin::factory()->create();
    $this->actingAs($this->admin, 'admin');
});

it('lists pending versions oldest first', function () {
    [$trip, [$a, $b]] = finishedTripWith($this, 2);
    $a->forceFill(['first_name' => 'Amira'])->save();
    saveReview($this, $a, $trip, ['organiser' => ['stars' => 4, 'text' => 'Fine'], 'place' => ['stars' => 5, 'text' => 'Oaks']])->assertOk();
    $this->travel(1)->minutes();
    approvedReview($this, $b, $trip, 5, null, 'First version');
    $this->travel(1)->minutes();
    saveReview($this, $b, $trip, ['organiser' => ['stars' => 2, 'text' => 'Edited']])->assertOk();

    $this->actingAs($this->admin, 'admin');
    $pending = Livewire::test(TripReviewsQueue::class)->instance()->getPending();

    expect($pending)->toHaveCount(2)
        ->and($pending[0])->toMatchArray([
            'camper' => 'Amira', 'trip' => $trip->title, 'organiser' => 'Momen',
            'organiserStars' => 4, 'organiserText' => 'Fine', 'placeStars' => 5, 'placeText' => 'Oaks', 'previous' => null,
        ])
        ->and($pending[1]['organiserText'])->toBe('Edited')
        ->and($pending[1]['previous'])->toBe(['organiserText' => 'First version', 'placeText' => null]);
});

it('approves and logs', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 4, 'text' => 'Fine']])->assertOk();
    $version = Review::query()->sole()->latest_version_id;
    $this->actingAs($this->admin, 'admin');

    Livewire::test(TripReviewsQueue::class)->callAction(TestAction::make('approve')->arguments(['version' => $version]));

    expect(Review::query()->sole()->live_version_id)->toBe($version);
    expect(AdminAction::query()->where('action', 'review.approve')->where('target_kind', 'review')->where('admin_id', $this->admin->id)->exists())->toBeTrue();
});

it('rejects with a reason and logs', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 1, 'text' => 'Insults']])->assertOk();
    $version = Review::query()->sole()->latest_version_id;
    $this->actingAs($this->admin, 'admin');

    Livewire::test(TripReviewsQueue::class)
        ->callAction(TestAction::make('reject')->arguments(['version' => $version]), data: ['reason' => ''])
        ->assertHasFormErrors(['reason' => 'required']);
    Livewire::test(TripReviewsQueue::class)
        ->callAction(TestAction::make('reject')->arguments(['version' => $version]), data: ['reason' => 'Insults are not allowed']);

    expect(Review::query()->sole()->latest->status)->toBe('rejected');
    expect(AdminAction::query()->where('action', 'review.reject')->exists())->toBeTrue();
});

it('serves a pending photo to admins only', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    $hash = uploadReviewPhoto($this, $camper, $trip);
    $this->flushHeaders();
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->admin, 'admin');

    $this->get("/admin/review-photos/{$hash}/480")->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->app['auth']->forgetGuards(); // a guest (Admin has no remember_token, so no logout())
    $this->get("/admin/review-photos/{$hash}/480")->assertRedirect();
});

it('lists stars-only reviews that went live by themselves, and removes one', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    $camper->forceFill(['first_name' => 'Rim'])->save();
    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 1, 'text' => null]])->assertOk();
    $this->actingAs($this->admin, 'admin');

    $live = Livewire::test(TripReviewsQueue::class)->instance()->getStarsOnly();
    expect($live)->toHaveCount(1)->and($live[0])->toMatchArray(['camper' => 'Rim', 'organiserStars' => 1]);

    Livewire::test(TripReviewsQueue::class)->callAction(TestAction::make('remove')->arguments(['review' => $live[0]['review']]));

    expect(Review::query()->sole()->removed_at)->not->toBeNull()
        ->and(Livewire::test(TripReviewsQueue::class)->instance()->getStarsOnly())->toBe([]);
    expect(AdminAction::query()->where('action', 'review.remove')->exists())->toBeTrue();
});
