<?php

namespace Modules\Reviews\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Reviews\Actions\SaveReview;

final class LeadingController
{
    /** POST /trips/{id}/leading {led}: a scanned camper's private answer, while the trip can be reviewed. */
    public function __invoke(Request $request, string $id, SaveReview $reviews): JsonResponse
    {
        $data = $request->validate(['led' => ['required', 'boolean']]);
        $userId = (string) $request->user()->getAuthIdentifier();
        $trip = $reviews->openTrip(strtolower($id), $userId);
        $now = now()->format('Y-m-d H:i:s.v');
        DB::table('organiser_led_answers')->updateOrInsert(
            ['trip_id' => $trip['tripId'], 'user_id' => $userId],
            ['organiser_id' => $trip['organiserId'], 'led' => (bool) $data['led'], 'updated_at' => $now, 'created_at' => $now],
        );

        return new JsonResponse(['led' => (bool) $data['led']]);
    }
}
