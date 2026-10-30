<?php

namespace Modules\Safety\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Contracts\People;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Services\NetworkPlace;

final class NetworksController
{
    /** GET /safety/networks: the open networks I'm in, with their key and roster. */
    public function index(Request $request, People $people, NetworkPlace $places): JsonResponse
    {
        $me = (string) $request->user()?->getAuthIdentifier();
        $networks = SafetyNetwork::query()
            ->where('ends_at', '>', now())
            ->whereIn('id', SafetyMember::query()->where('user_id', $me)->select('network_id'))
            ->with('members')
            ->orderBy('ends_at')
            ->get();
        $profiles = $people->publicProfiles($networks->flatMap(fn ($n) => $n->members->pluck('user_id'))->unique()->values()->all());

        return response()->json([
            'data' => $networks->map(fn (SafetyNetwork $n) => [
                'id' => $n->id,
                'kind' => $n->kind,
                'subjectId' => $n->subject_id,
                'key' => $n->key,
                'endsAt' => $n->ends_at->toIso8601String(),
                'place' => $places->of($n),
                'myIndex' => $n->members->firstWhere('user_id', $me)?->member_index,
                'members' => $n->members->map(fn (SafetyMember $m) => [
                    'index' => $m->member_index,
                    'userId' => $m->user_id,
                    'firstName' => $profiles[$m->user_id]['firstName'] ?? null,
                    'role' => $m->user_id === $n->organiser_id ? 'organiser' : 'camper',
                ])->values()->all(),
            ])->values()->all(),
            'serverTime' => now()->toIso8601String(),
        ]);
    }
}
