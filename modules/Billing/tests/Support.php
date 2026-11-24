<?php

use Illuminate\Testing\TestResponse;
use Modules\Billing\Contracts\CentreSubscriptions;
use Modules\Billing\Models\CreditPack;
use Modules\Identity\Models\User;
use Modules\Media\Testing\Images;
use Modules\Organisers\Models\Organiser;

/** A trip-ready, certified organiser. */
function creditsOrganiser(array $attributes = []): User
{
    $user = tripReady($attributes);
    Organiser::query()->create(['user_id' => $user->id, 'certified_at' => now(), 'public_phone' => '+21671000000']);

    return $user;
}

function creditPack(int $credits): CreditPack
{
    return CreditPack::query()->where('credits', $credits)->sole();
}

function buyPack($test, User $user, string $packId): TestResponse
{
    return $test->withToken(tokenFor($user))
        ->post('/api/v1/me/credits/purchases', ['packId' => $packId, 'receipt' => Images::upload(Images::jpeg())], ['Accept' => 'application/json']);
}

/** A centre whose subscription runs far ahead (bookable as far as money goes). */
function subscribe(string $centreId): void
{
    app(CentreSubscriptions::class)->setUntil($centreId, '2099-12-31', 'test');
}

function unsubscribe(string $centreId): void
{
    app(CentreSubscriptions::class)->setUntil($centreId, null, 'test');
}
