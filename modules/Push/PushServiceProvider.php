<?php

namespace Modules\Push;

use Illuminate\Support\Facades\Event;
use Modules\Chat\Events\MessagePosted;
use Modules\Push\Listeners\SendPushes;
use Modules\Shared\Events\ApplicationDecided;
use Modules\Shared\Events\BookingChanged;
use Modules\Shared\Events\CarChanged;
use Modules\Shared\Events\CreditsExpiring;
use Modules\Shared\Events\FriendRequestChanged;
use Modules\Shared\Events\NoticeIssued;
use Modules\Shared\Events\OutingStarted;
use Modules\Shared\Events\PartyChanged;
use Modules\Shared\Events\PaymentDecided;
use Modules\Shared\Events\ReportResolved;
use Modules\Shared\Events\RequestChanged;
use Modules\Shared\Events\ReviewDecided;
use Modules\Shared\Events\ReviewInviteDue;
use Modules\Shared\Events\SafetyEventStored;
use Modules\Shared\Events\SafetyNudgeDue;
use Modules\Shared\Events\SafetyRosterChanged;
use Modules\Shared\Events\HikeWindowOpening;
use Modules\Shared\Events\SafetyRoundRequested;
use Modules\Shared\Events\StayReminderDue;
use Modules\Shared\Events\StayReviewInviteDue;
use Modules\Shared\Events\SubscriptionEnding;
use Modules\Shared\Events\TripReminderDue;
use Modules\Shared\Places\PlaceModerated;
use Modules\Shared\Providers\ModuleServiceProvider;

class PushServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Push';
    }

    public function boot(): void
    {
        parent::boot();
        $this->loadTranslationsFrom($this->modulePath('lang'), 'push');
        Event::listen(MessagePosted::class, [SendPushes::class, 'message']);
        Event::listen(RequestChanged::class, [SendPushes::class, 'requestChanged']);
        Event::listen(TripReminderDue::class, [SendPushes::class, 'reminder']);
        Event::listen(BookingChanged::class, [SendPushes::class, 'bookingChanged']);
        Event::listen(CarChanged::class, [SendPushes::class, 'carChanged']);
        Event::listen(StayReminderDue::class, [SendPushes::class, 'stayReminder']);
        Event::listen(StayReviewInviteDue::class, [SendPushes::class, 'stayReviewInvite']);
        Event::listen(ApplicationDecided::class, [SendPushes::class, 'application']);
        Event::listen(PlaceModerated::class, [SendPushes::class, 'place']);
        Event::listen(PartyChanged::class, [SendPushes::class, 'party']);
        Event::listen(SafetyEventStored::class, [SendPushes::class, 'safetyEvent']);
        Event::listen(SafetyRoundRequested::class, [SendPushes::class, 'safetyRound']);
        Event::listen(HikeWindowOpening::class, [SendPushes::class, 'hikeWindow']);
        Event::listen(SafetyRosterChanged::class, [SendPushes::class, 'safetyRoster']);
        Event::listen(SafetyNudgeDue::class, [SendPushes::class, 'safetyNudge']);
        Event::listen(OutingStarted::class, [SendPushes::class, 'outingStarted']);
        Event::listen(FriendRequestChanged::class, [SendPushes::class, 'friend']);
        Event::listen(ReportResolved::class, [SendPushes::class, 'report']);
        Event::listen(ReviewInviteDue::class, [SendPushes::class, 'reviewInvite']);
        Event::listen(ReviewDecided::class, [SendPushes::class, 'reviewDecided']);
        Event::listen(NoticeIssued::class, [SendPushes::class, 'notice']);
        Event::listen(CreditsExpiring::class, [SendPushes::class, 'creditsExpiring']);
        Event::listen(SubscriptionEnding::class, [SendPushes::class, 'subscriptionEnding']);
        Event::listen(PaymentDecided::class, [SendPushes::class, 'paymentDecided']);
    }
}
