<?php

namespace Modules\Safety\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Safety\Actions\StoreEvents;
use Modules\Safety\Models\SafetyEvent;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

final class EventsController
{
    /** POST /safety/{id}/events: alarm events a phone made or carried. */
    public function store(Request $request, string $id, StoreEvents $store): JsonResponse
    {
        $request->validate(['events' => ['required', 'array', 'max:50'], 'events.*' => ['string', 'max:700']]);
        $userId = (string) $request->user()?->getAuthIdentifier();
        $network = $this->networkFor($id, $userId);
        $new = $store($network, $userId, array_values($request->input('events')));

        return response()->json(['stored' => count($new), 'serverTime' => now()->toIso8601String()]);
    }

    /** GET /safety/{id}/events: every alarm event of the network, oldest first, for phones to catch up. */
    public function index(Request $request, string $id): JsonResponse
    {
        $network = $this->networkFor($id, (string) $request->user()?->getAuthIdentifier());
        $data = SafetyEvent::query()->where('network_id', $network->id)->orderBy('at')->orderBy('id')->get()
            ->map(fn (SafetyEvent $e) => base64_encode($e->bytes))->values()->all();

        return response()->json(['data' => $data, 'serverTime' => now()->toIso8601String()]);
    }

    private function networkFor(string $id, string $userId): SafetyNetwork
    {
        $network = SafetyNetwork::query()->find($id);
        if ($network === null || ! SafetyMember::query()->where(['network_id' => $id, 'user_id' => $userId])->exists()) {
            throw new ApiException(ApiErrorCode::Forbidden, 'Not in this network');
        }

        return $network;
    }
}
