<?php

namespace Modules\Trips\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Trips\Actions\PublishRoute;
use Modules\Trips\Models\SeriesHike;
use Modules\Trips\Services\TripPresenter;

final class RoutesController
{
    public function store(Request $request, string $id, PublishRoute $publish, TripPresenter $presenter): JsonResponse
    {
        $data = $request->validate([
            'points' => ['required', 'array', 'min:2'],
            'points.*' => ['array', 'min:2', 'max:3'],
            'points.*.0' => ['required', 'numeric', 'between:-180,180'],
            'points.*.1' => ['required', 'numeric', 'between:-90,90'],
            'points.*.2' => ['nullable', 'numeric'],
            'meetingPoints' => ['required', 'array', 'min:1', 'max:200'],
            'meetingPoints.*.lng' => ['required', 'numeric'],
            'meetingPoints.*.lat' => ['required', 'numeric'],
            'meetingPoints.*.source' => ['required', Rule::in(['signal', 'hand', 'app'])],
            'meetingPoints.*.label' => ['present', 'nullable', 'string', 'max:60'],
            'meetingPoints.*.operator' => ['present', 'nullable', 'string', 'max:40'],
            'meetingPoints.*.checkedAt' => ['present', 'nullable', 'date'],
            'recordedAt' => ['required', 'date'],
        ]);
        $route = $publish(SeriesHike::query()->findOrFail($id), $request->user()->id, $data);

        return new JsonResponse(['route' => $presenter->routeSummary($route), 'status' => $route->status], 201);
    }
}
