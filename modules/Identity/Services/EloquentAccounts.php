<?php

namespace Modules\Identity\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\Accounts;
use Modules\Identity\Http\ProfileResource;
use Modules\Identity\Models\User;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Events\ContactConfirmed;
use Modules\Shared\Events\UserBanned;
use Modules\Shared\Events\UserUnbanned;
use Modules\Shared\Support\ContactHash;
use Throwable;

final class EloquentAccounts implements Accounts
{
    public function signInWithPhone(string $phone): array
    {
        $user = User::query()->where('phone', $phone)->first();
        $isNew = false;

        if ($user === null) {
            try {
                $user = new User;
                $user->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();
                $isNew = true;
                $this->contactConfirmed($user->id, $phone);
            } catch (UniqueConstraintViolationException) {
                // Two verifies for the same new phone raced; the other one created it.
                $user = User::query()->where('phone', $phone)->firstOrFail();
            }
        }

        if (! $isNew && $user->phone_verified_at === null) {
            $user->forceFill(['phone_verified_at' => now()])->save();
            $this->contactConfirmed($user->id, $phone);
        }

        return $this->respond($user, $isNew);
    }

    public function createAccount(?string $firstName, ?string $lastName, ?string $email): string
    {
        $user = new User;
        $user->forceFill(['first_name' => $firstName, 'last_name' => $lastName, 'email' => $email])->save();

        return $user->id;
    }

    public function profile(string $userId): array
    {
        return ProfileResource::make(User::query()->findOrFail($userId))->resolve();
    }

    public function authResponse(string $userId, bool $isNew): array
    {
        return $this->respond(User::query()->findOrFail($userId), $isNew);
    }

    public function ownerOfPhone(string $phone): ?string
    {
        return User::query()->where('phone', $phone)->value('id');
    }

    public function attachPhone(string $userId, string $phone): array
    {
        $user = User::query()->findOrFail($userId);
        $owner = $this->ownerOfPhone($phone);
        if ($owner !== null && $owner !== $userId) {
            throw new ApiException(ApiErrorCode::PhoneTaken, 'Phone in use');
        }

        try {
            $user->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();
        } catch (UniqueConstraintViolationException) {
            throw new ApiException(ApiErrorCode::PhoneTaken, 'Phone in use');
        }
        $this->contactConfirmed($userId, $phone);

        return ProfileResource::make($user)->resolve();
    }

    public function confirmEmail(string $userId, string $email): void
    {
        $email = mb_strtolower(trim($email));
        $user = User::query()->findOrFail($userId);

        if (User::query()->where('confirmed_email', $email)->whereKeyNot($userId)->exists()) {
            return;
        }

        try {
            $user->forceFill(['confirmed_email' => $email, 'email' => $user->email ?: $email])->save();
        } catch (UniqueConstraintViolationException) {
            return; // another account confirmed it in between
        }
        $this->contactConfirmed($userId, $email);
    }

    private function contactConfirmed(string $userId, string $normalised): void
    {
        // A side effect must never fail a sign-in whose account row is already written.
        try {
            event(new ContactConfirmed($userId, ContactHash::of($normalised)));
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function ban(string $userId, string $reason, string $adminId): void
    {
        DB::transaction(function () use ($userId, $reason) {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $user->forceFill(['banned_at' => now(), 'ban_reason' => $reason])->save();
            $user->tokens()->delete();
            event(new UserBanned($userId));
        });
    }

    public function unban(string $userId, string $adminId): void
    {
        DB::transaction(function () use ($userId) {
            User::query()->findOrFail($userId)->forceFill(['banned_at' => null, 'ban_reason' => null])->save();
            event(new UserUnbanned($userId));
        });
    }

    public function isBanned(string $userId): bool
    {
        return User::query()->whereKey($userId)->whereNotNull('banned_at')->exists();
    }

    /** @return array{token: string, profile: array<string, mixed>, isNew: bool} */
    private function respond(User $user, bool $isNew): array
    {
        // Every sign-in (phone, provider) passes here: a banned account gets no token.
        if ($user->banned_at !== null) {
            throw new ApiException(ApiErrorCode::Banned, 'Account closed');
        }

        return ['token' => $this->issueToken($user), 'profile' => ProfileResource::make($user)->resolve(), 'isNew' => $isNew];
    }

    private function issueToken(User $user): string
    {
        $token = $user->createToken('app', ['*'], now()->addDays((int) config('identity.token_days')))->plainTextToken;

        $keep = $user->tokens()->latest('id')->limit((int) config('identity.max_tokens'))->pluck('id');
        $user->tokens()->whereNotIn('id', $keep)->delete();

        return $token;
    }
}
