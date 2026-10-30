<?php

namespace Modules\Identity\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Events\AccountDeleting;
use Modules\Identity\Models\User;
use Modules\Shared\Events\EmergencyContactChanged;

final class MeController
{
    public function show(Request $request): JsonResponse
    {
        return new JsonResponse(ProfileResource::make($this->user($request))->resolve());
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $user->fill($request->columns());
        if ($request->changesEmail($user)) {
            $user->forceFill(['confirmed_email' => null]);
        }
        // Saved again unchanged still counts: that is how a contact who stopped updates is asked again.
        $contactChanged = $request->has('emergencyContact');
        $user->save();
        if ($contactChanged) {
            event(new EmergencyContactChanged($user->id));
        }

        return new JsonResponse(ProfileResource::make($user)->resolve());
    }

    public function signOut(Request $request): Response
    {
        $this->user($request)->currentAccessToken()->delete();

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        $user = $this->user($request);

        DB::transaction(function () use ($user) {
            event(new AccountDeleting($user->id, $user->phone));
            $user->tokens()->delete();
            $user->delete();
        });

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
