<?php

use Illuminate\Support\Facades\Http;
use Modules\Identity\Models\User;
use Modules\Push\Models\PushToken;
use Modules\Shared\Events\ReviewDecided;
use Modules\Shared\Events\ReviewInviteDue;

beforeEach(function () {
    $this->withoutDefer();
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
});

function reviewer(string $locale = 'en'): User
{
    $user = User::factory()->create(['first_name' => 'Mohamed']);
    PushToken::query()->create(['user_id' => $user->id, 'token' => "ExponentPushToken[{$user->id}]", 'platform' => 'android', 'locale' => $locale, 'last_seen_at' => now()]);

    return $user;
}

function reviewPushes(User $user): array
{
    return Http::recorded()->flatMap(fn ($pair) => $pair[0]->data())->where('to', "ExponentPushToken[{$user->id}]")->values()->all();
}

$place = ['ar' => 'عين دراهم', 'fr' => 'Aïn Draham', 'en' => 'Ain Draham'];

it('invites to review the morning after', function () use ($place) {
    $camper = reviewer();

    event(new ReviewInviteDue($camper->id, 'trip1', $place));

    expect(reviewPushes($camper))->toHaveCount(1)
        ->and(reviewPushes($camper)[0])->toMatchArray([
            'title' => 'Welcome back from Ain Draham',
            'body' => 'Tell us how it went.',
            'data' => ['type' => 'trip_review', 'tripId' => 'trip1'],
        ]);
});

it('speaks Darija to an Arabic phone', function () use ($place) {
    $camper = reviewer('ar');

    event(new ReviewInviteDue($camper->id, 'trip1', $place));

    expect(reviewPushes($camper)[0]['title'])->toBe('حمد الله على السلامة من عين دراهم');
});

it('tells the camper when the review is live or not published', function () use ($place) {
    $camper = reviewer();

    event(new ReviewDecided('rev1', $camper->id, 'trip1', 'approved', $place));
    event(new ReviewDecided('rev1', $camper->id, 'trip1', 'rejected', $place));

    expect(array_column(reviewPushes($camper), 'title'))->toBe(['Your review of Ain Draham is live', "Your review of Ain Draham wasn't published. See why."])
        ->and(reviewPushes($camper)[1]['data'])->toBe(['type' => 'review', 'tripId' => 'trip1', 'status' => 'rejected']);
});
