<?php

namespace Modules\Shared\Errors;

/**
 * Server-side ApiErrorCode values from src/api/types.ts. `network` and
 * `provider_cancelled` are produced by the app itself, never by the server.
 */
enum ApiErrorCode: string
{
    case Validation = 'validation';
    case InvalidCode = 'invalid_code';
    case CodeExpired = 'code_expired';
    case RateLimited = 'rate_limited';
    case Unauthenticated = 'unauthenticated';
    case NotFound = 'not_found';
    case PhoneTaken = 'phone_taken';
    case ProviderUnavailable = 'provider_unavailable';
    case Server = 'server';
    case Forbidden = 'forbidden';
    case NotTripReady = 'not_trip_ready';
    case WomenOnlyRequired = 'women_only_required';
    case VerifiedRequired = 'verified_required';
    case NotCertified = 'not_certified';
    case AlreadyRequested = 'already_requested';
    case OwnTrip = 'own_trip';
    case TripLocked = 'trip_locked';
    case TripNotOpen = 'trip_not_open';
    case TripFull = 'trip_full';
    case VehicleFull = 'vehicle_full';
    case TransportLocked = 'transport_locked';
    case ChangePending = 'change_pending';
    case CarFull = 'car_full';
    case CarHasRiders = 'car_has_riders';
    case AlreadyInCar = 'already_in_car';
    case NotDriving = 'not_driving';
    case NotOnTrip = 'not_on_trip';
    case HikesLocked = 'hikes_locked';
    case HikeOutsideTrip = 'hike_outside_trip';
    case NotAccepted = 'not_accepted';
    case ConversationClosed = 'conversation_closed';
    case MessageTooLong = 'message_too_long';
    case PhotoInvalid = 'photo_invalid';
    case AlreadyInParty = 'already_in_party';
    case PartyFull = 'party_full';
    case PartyLocked = 'party_locked';
    case NotLeader = 'not_leader';
    case PartyNotReady = 'party_not_ready';
    case LookupLimited = 'lookup_limited';
    case SelfFriend = 'self_friend';
    case AlreadyFriends = 'already_friends';
    case Banned = 'banned';
    case ReviewClosed = 'review_closed';
    case ReviewRemoved = 'review_removed';
    case NothingOwed = 'nothing_owed';
    case OrganiserAccount = 'organiser_account';
    case AlreadyManaging = 'already_managing';
    case CentreHasManager = 'centre_has_manager';
    case CentreManager = 'centre_manager';
    case NotCentreManager = 'not_centre_manager';
    case NotBookable = 'not_bookable';
    case TooLateForToday = 'too_late_for_today';
    case AlreadyBooked = 'already_booked';
    case GroupDoesNotFit = 'group_does_not_fit';
    case NoRoom = 'no_room';
    case PartyBusy = 'party_busy';
    case ScanWindowOver = 'scan_window_over';
    case MorePlacesThanPeople = 'more_places_than_people';
    case CentreClosed = 'centre_closed';
    case PartyGrew = 'party_grew';
    case ManagerContactMissing = 'manager_contact_missing';
    case RouteInvalid = 'route_invalid';
    case NotEnoughCredits = 'not_enough_credits';
    case CommunityLimit = 'community_limit';
    case PaymentWaiting = 'payment_waiting';

    public function status(): int
    {
        return match ($this) {
            self::Validation, self::InvalidCode, self::CodeExpired => 422,
            self::RateLimited, self::LookupLimited => 429,
            self::Unauthenticated => 401,
            self::NotFound => 404,
            self::PhoneTaken => 409,
            self::ProviderUnavailable => 503,
            self::Server => 500,
            self::NotOnTrip, self::Forbidden, self::NotCentreManager, self::Banned, self::NotLeader, self::NotCertified, self::WomenOnlyRequired, self::VerifiedRequired => 403,
            self::NotDriving, self::NotTripReady, self::ReviewClosed, self::OwnTrip, self::SelfFriend, self::MessageTooLong, self::PhotoInvalid => 422,
            self::AlreadyRequested, self::TripLocked, self::TripNotOpen, self::TripFull, self::VehicleFull, self::TransportLocked, self::HikesLocked, self::NotAccepted, self::ConversationClosed,
            self::AlreadyInParty, self::PartyFull, self::PartyLocked, self::PartyNotReady, self::AlreadyFriends, self::ReviewRemoved, self::NothingOwed,
            self::OrganiserAccount, self::AlreadyManaging, self::CentreHasManager, self::CentreManager,
            self::NotBookable, self::TooLateForToday, self::AlreadyBooked, self::NoRoom, self::PartyBusy, self::ScanWindowOver,
            self::CentreClosed, self::PartyGrew, self::ManagerContactMissing, self::PaymentWaiting,
            self::ChangePending, self::CarFull, self::CarHasRiders, self::AlreadyInCar => 409,
            self::GroupDoesNotFit, self::MorePlacesThanPeople, self::RouteInvalid, self::HikeOutsideTrip, self::CommunityLimit => 422,
            self::NotEnoughCredits => 402,
        };
    }
}
