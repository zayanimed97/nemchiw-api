<?php

use Illuminate\Support\Facades\Event;
use Modules\Identity\Contracts\Accounts;
use Modules\Identity\Contracts\People;
use Modules\Identity\Models\User;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Events\UserBanned;
use Modules\Shared\Events\UserUnbanned;

function bannedFromPhone(string $phone): User
{
    app(Accounts::class)->signInWithPhone($phone);
    $user = User::query()->where('phone', $phone)->firstOrFail();
    app(Accounts::class)->ban($user->id, 'Harassment', 'admin-1');

    return $user->fresh();
}

it('signs a banned person out everywhere', function () {
    $token = app(Accounts::class)->signInWithPhone('+21620123456')['token'];
    $this->withToken($token)->getJson('/api/v1/me')->assertOk();

    $user = User::query()->where('phone', '+21620123456')->firstOrFail();
    app(Accounts::class)->ban($user->id, 'Harassment', 'admin-1');
    app('auth')->forgetGuards();

    expect($user->tokens()->count())->toBe(0);
    expect($user->fresh()->banned_at)->not->toBeNull()
        ->and($user->fresh()->ban_reason)->toBe('Harassment');
    $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
});

it('refuses sign-in to a banned person', function () {
    bannedFromPhone('+21620123456');

    expect(fn () => app(Accounts::class)->signInWithPhone('+21620123456'))
        ->toThrow(fn (ApiException $e) => expect($e->error)->toBe(ApiErrorCode::Banned));
});

it('refuses a provider sign-in to a banned person', function () {
    $user = bannedFromPhone('+21620123456');

    expect(fn () => app(Accounts::class)->authResponse($user->id, false))
        ->toThrow(fn (ApiException $e) => expect($e->error)->toBe(ApiErrorCode::Banned));
});

it('answers banned with 403 over HTTP', function () {
    expect(ApiErrorCode::Banned->status())->toBe(403);
});

it('hides a banned person from public profiles', function () {
    $kept = User::factory()->create(['first_name' => 'Amira']);
    $user = bannedFromPhone('+21620123456');

    $profiles = app(People::class)->publicProfiles([$kept->id, $user->id]);

    expect(array_keys($profiles))->toBe([$kept->id]);
});

it('lets an unbanned person sign in again', function () {
    $user = bannedFromPhone('+21620123456');
    app(Accounts::class)->unban($user->id, 'admin-1');

    $result = app(Accounts::class)->signInWithPhone('+21620123456');

    expect($result['profile']['id'])->toBe($user->id);
    expect($user->fresh()->banned_at)->toBeNull()->and($user->fresh()->ban_reason)->toBeNull();
    expect(app(Accounts::class)->isBanned($user->id))->toBeFalse();
});

it('dispatches UserBanned and UserUnbanned', function () {
    Event::fake([UserBanned::class, UserUnbanned::class]);
    $user = User::factory()->create();

    app(Accounts::class)->ban($user->id, 'Fake profile', 'admin-1');
    expect(app(Accounts::class)->isBanned($user->id))->toBeTrue();
    app(Accounts::class)->unban($user->id, 'admin-1');

    Event::assertDispatched(UserBanned::class, fn (UserBanned $e) => $e->userId === $user->id);
    Event::assertDispatched(UserUnbanned::class, fn (UserUnbanned $e) => $e->userId === $user->id);
});
