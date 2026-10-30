<?php

namespace Modules\Safety\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Safety\Actions\AnswerAsks;
use Modules\Safety\Actions\StoreStatuses;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetyStatus;
use Modules\Safety\Services\NetworkPlace;
use Modules\Safety\Support\Distance;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

final class StatusesController
{
    /** POST /safety/{id}/statuses: a phone's table, from a member with data. */
    public function store(Request $request, string $id, StoreStatuses $store, AnswerAsks $asks): JsonResponse
    {
        $request->validate(['entries' => ['required', 'array', 'max:21'], 'entries.*' => ['string', 'max:64']]);
        $userId = (string) $request->user()?->getAuthIdentifier();
        $network = $this->networkFor($id, $userId);
        $newer = $store($network, $userId, array_values($request->input('entries')));
        $asks->afterUpload($network, $newer);

        return response()->json(['stored' => count($newer), 'serverTime' => now()->toIso8601String()]);
    }

    /** GET /safety/{id}/statuses: campers see names and times; the organiser sees everything. */
    public function index(Request $request, string $id, NetworkPlace $places): JsonResponse
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $network = $this->networkFor($id, $userId);
        $organiser = $network->organiser_id === $userId;
        $indexOf = SafetyMember::query()->where('network_id', $network->id)->pluck('member_index', 'user_id');
        $place = $organiser ? $places->of($network) : null;

        $data = SafetyStatus::query()->where('network_id', $network->id)->orderBy('member_index')->get()
            ->map(function (SafetyStatus $s) use ($organiser, $indexOf, $place) {
                $viaIndex = $indexOf[$s->via_user_id] ?? null;
                $row = [
                    'index' => $s->member_index,
                    'heardAt' => $s->status_at->toIso8601String(),
                    'via' => $viaIndex === null || $viaIndex === $s->member_index ? null : ['index' => $viaIndex],
                    'sharingOff' => $s->sharing_off,
                ];
                if (! $organiser) {
                    return $row;
                }
                $hasPosition = $s->lat !== null && $s->lng !== null;

                return $row + [
                    'battery' => $s->battery,
                    'hasData' => $s->has_data,
                    'charging' => $s->charging,
                    'position' => $hasPosition ? ['lat' => $s->lat, 'lng' => $s->lng, 'accuracyM' => $s->accuracy_m, 'at' => $s->position_at?->toIso8601String()] : null,
                    'distanceM' => $hasPosition && $place !== null ? Distance::metres($s->lat, $s->lng, $place['lat'], $place['lng']) : null,
                ];
            })->values()->all();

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
