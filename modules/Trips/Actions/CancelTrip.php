<?php

namespace Modules\Trips\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Billing\Contracts\TripCredits;
use Modules\Organisers\Contracts\OrganiserRecords;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Services\CancelRefunds;
use Modules\Trips\Services\TripWeatherChecks;
use Modules\Trips\Support\RequestStatus;
use Modules\Trips\Support\TripStatus;

final class CancelTrip
{
    public function __construct(
        private readonly RequestTransitions $transitions,
        private readonly OrganiserRecords $records,
        private readonly TripCredits $credits,
        private readonly CancelRefunds $refunds,
        private readonly TripWeatherChecks $weather,
    ) {}

    /**
     * `$by`: organiser (counts on the record, needs a reason), system (a rejected or stale draft:
     * refunded, not counted) or admin (a take-down or a ban: not refunded, not counted).
     *
     * @return array{trip: Trip, refunded: int, refundReason: ?string}
     */
    public function __invoke(Trip $trip, string $actorId, string $by = 'organiser', ?string $reason = null): array
    {
        // Decided without the row lock: the weather call may take seconds and must not block accepts.
        $trip = Trip::query()->findOrFail($trip->id);
        if ($by === 'organiser' && $trip->organiser_id !== $actorId) {
            throw new ApiException(ApiErrorCode::Forbidden, 'Only the organiser can cancel this trip');
        }
        if (! in_array($trip->status, [TripStatus::DRAFT, TripStatus::PUBLISHED], true)) {
            throw new ApiException(ApiErrorCode::TripNotOpen, 'This trip is already closed');
        }
        $decision = $this->refunds->decide($trip, $by);
        if ($decision['now'] !== null) {
            $this->weather->snapshot($trip, 'cancel', $decision['now']);
        }

        return DB::transaction(function () use ($trip, $by, $reason, $decision) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            if (! in_array($trip->status, [TripStatus::DRAFT, TripStatus::PUBLISHED], true)) {
                throw new ApiException(ApiErrorCode::TripNotOpen, 'This trip is already closed');
            }
            $counts = $by === 'organiser';
            // The reason is saved first: the request endings below tell campers, and they read it.
            $trip->forceFill(['cancel_reason' => $counts ? $reason : null, 'cancelled_by' => $by])->save();
            $cancelledCampers = 0;
            foreach (TripRequest::query()->where('trip_id', $trip->id)->whereIn('status', RequestStatus::OPEN)->get() as $request) {
                if ($request->status === RequestStatus::PENDING) {
                    $this->transitions->end($request, RequestStatus::DECLINED, $by, 'trip_cancelled');
                } else {
                    $this->transitions->end($request, RequestStatus::CANCELLED, $by, 'trip_cancelled');
                    $cancelledCampers += max(1, $request->members()->count());
                }
            }
            $wasPublished = $trip->status === TripStatus::PUBLISHED;
            $trip->forceFill(['status' => TripStatus::CANCELLED, 'cancelled_at' => now()])->save();
            if ($counts && $wasPublished) {
                $this->records->bump($trip->organiser_id, 'cancelled_trips');
                if ($cancelledCampers > 0) {
                    $this->records->bump($trip->organiser_id, 'cancelled_campers', $cancelledCampers);
                }
            }
            // An accept that landed meanwhile ends "nobody was accepted".
            if ($decision['refundReason'] === 'none_accepted' && $trip->first_accepted_at !== null) {
                $decision['refundable'] = 0;
            }
            $refunded = $decision['refundable'] > 0
                ? $this->credits->refund($trip->organiser_id, $trip->id, (string) $decision['refundReason'])
                : 0;

            return ['trip' => $trip, 'refunded' => $refunded, 'refundReason' => $refunded > 0 ? $decision['refundReason'] : null];
        });
    }
}
