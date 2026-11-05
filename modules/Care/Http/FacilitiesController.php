<?php

namespace Modules\Care\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\Care\Models\Facility;
use Modules\Shared\Places\SyncFeed;

/** GET /facilities?updatedSince=: the same feed rules as the places. Public: nearest care works signed out. */
final class FacilitiesController
{
    public function __invoke(Request $request): JsonResponse
    {
        return SyncFeed::respond($request, Facility::withTrashed(), fn (Collection $rows) => $rows->map(fn (Facility $f) => $f->toFeed())->values()->all());
    }
}
