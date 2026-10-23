<?php

namespace Modules\Centres\Http;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Centres\Contracts\CentreListing;
use Modules\Centres\Models\Centre;

/** What's left for a stay, live. Tonight closes to requests at 13:00 Tunis. */
final class AvailabilityController
{
    public const TODAY_CLOSES = 13;

    public function __invoke(Request $request, string $id, CentreListing $listing): JsonResponse
    {
        $input = $request->validate([
            'checkIn' => ['required', 'date_format:Y-m-d'],
            'nights' => ['required', 'integer', 'between:1,14'],
        ]);
        Centre::query()->findOrFail($id);
        $now = CarbonImmutable::now('Africa/Tunis');
        $todayClosed = $input['checkIn'] === $now->format('Y-m-d') && $now->greaterThanOrEqualTo($now->setTime(self::TODAY_CLOSES, 0));

        return new JsonResponse([
            ...$listing->left($id, $input['checkIn'], (int) $input['nights']),
            'todayClosed' => $todayClosed,
            'bookable' => $listing->bookable($id),
        ]);
    }
}
