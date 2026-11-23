<?php

namespace Modules\Safety\Outings;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

final class OutingsController
{
    /** POST /outings/{id}/sync: the outing as this phone knows it, and the events it holds. */
    public function sync(Request $request, string $id, SyncOuting $sync): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:camp,hike'],
            'name' => ['required', 'string', 'max:60'],
            'startsAt' => ['required', 'date'],
            'endsAt' => ['required', 'date', 'after:startsAt', 'before:+15 days'],
            'place' => ['nullable', 'array'],
            'place.lat' => ['required_with:place', 'numeric', 'between:-90,90'],
            'place.lng' => ['required_with:place', 'numeric', 'between:-180,180'],
            'key' => ['required', 'string', 'max:64'],
            'leaderKey' => ['required', 'string', 'max:64'],
            'events' => ['present', 'array', 'max:50'],
            'events.*' => ['string', 'max:700'],
        ]);
        $key = base64_decode($data['key'], true);
        if ($key === false || strlen($key) !== 32) {
            throw new ApiException(ApiErrorCode::Validation, 'key must be 32 bytes, base64');
        }
        $leaderKey = base64_decode($data['leaderKey'], true);
        if ($leaderKey === false || strlen($leaderKey) !== 32) {
            throw new ApiException(ApiErrorCode::Validation, 'leaderKey must be 32 bytes, base64');
        }
        $userId = (string) $request->user()?->getAuthIdentifier();
        $stored = $sync(strtolower($id), $userId, $data, $key, $leaderKey, array_values($data['events']));

        return response()->json(['stored' => $stored, 'serverTime' => now()->toIso8601String()]);
    }
}
