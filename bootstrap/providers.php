<?php

use App\Providers\AppServiceProvider;
use Modules\Admin\AdminServiceProvider;
use Modules\Admin\Filament\AdminPanelProvider;
use Modules\Billing\BillingServiceProvider;
use Modules\Bookings\BookingsServiceProvider;
use Modules\Care\CareServiceProvider;
use Modules\Centres\CentresServiceProvider;
use Modules\Chat\ChatServiceProvider;
use Modules\Identity\IdentityServiceProvider;
use Modules\Media\MediaServiceProvider;
use Modules\Organisers\OrganisersServiceProvider;
use Modules\Otp\OtpServiceProvider;
use Modules\Parties\PartiesServiceProvider;
use Modules\Push\PushServiceProvider;
use Modules\Reports\ReportsServiceProvider;
use Modules\Reviews\ReviewsServiceProvider;
use Modules\Safety\SafetyServiceProvider;
use Modules\Shared\SharedServiceProvider;
use Modules\SocialAuth\SocialAuthServiceProvider;
use Modules\Spots\SpotsServiceProvider;
use Modules\Trails\TrailsServiceProvider;
use Modules\Trips\TripsServiceProvider;
use Modules\Verification\VerificationServiceProvider;
use Modules\Weather\WeatherServiceProvider;

return [
    AppServiceProvider::class,
    SharedServiceProvider::class,
    SpotsServiceProvider::class,
    TrailsServiceProvider::class,
    CentresServiceProvider::class,
    CareServiceProvider::class,
    IdentityServiceProvider::class,
    OtpServiceProvider::class,
    SocialAuthServiceProvider::class,
    MediaServiceProvider::class,
    OrganisersServiceProvider::class,
    WeatherServiceProvider::class,
    TripsServiceProvider::class,
    BookingsServiceProvider::class,
    PartiesServiceProvider::class,
    ReviewsServiceProvider::class,
    BillingServiceProvider::class,
    ReportsServiceProvider::class,
    ChatServiceProvider::class,
    PushServiceProvider::class,
    SafetyServiceProvider::class,
    VerificationServiceProvider::class,
    AdminServiceProvider::class,
    AdminPanelProvider::class,
];
