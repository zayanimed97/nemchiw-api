<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Modules\Billing\Actions\DecidePayment;
use Modules\Billing\Models\CreditEntry;
use Modules\Billing\Models\Payment;
use Modules\Billing\Services\Settings;
use Modules\Billing\Support\Reference;
use Modules\Organisers\Contracts\OrganiserRecords;
use Modules\Organisers\Models\Organiser;
use Modules\Organisers\Models\OrganiserApplication;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->travelTo(CarbonImmutable::parse('2026-11-27T10:00:00Z'));
    $this->momen = creditsOrganiser(['first_name' => 'Momen']);
});

function applyWith($test, $user, ?string $code)
{
    return $test->withToken(tokenFor($user))->postJson('/api/v1/me/organiser-application', [
        'name' => 'Rando Sud', 'regions' => ['tozeur'], 'experienceYears' => 3, 'referralCode' => $code,
    ]);
}

/** Sami applied with Momen's code and was certified. */
function referredOrganiser($test)
{
    $sami = tripReady(['first_name' => 'Sami']);
    applyWith($test, $sami, Reference::forUser($test->momen->id))->assertOk();
    Organiser::query()->create(['user_id' => $sami->id, 'certified_at' => now()]);

    return $sami;
}

function acceptLatestPayment(): void
{
    app(DecidePayment::class)->accept(Payment::query()->where('status', 'pending')->sole()->id, 'admin-1');
}

it('keeps who sent a new organiser, from their code', function () {
    $sami = tripReady();

    applyWith($this, $sami, strtolower(Reference::forUser($this->momen->id)))->assertOk();

    expect(OrganiserApplication::query()->where('user_id', $sami->id)->value('referred_by'))->toBe($this->momen->id);
});

it('keeps the code when the application is saved again without it', function () {
    $sami = tripReady();
    applyWith($this, $sami, Reference::forUser($this->momen->id))->assertOk();

    $this->withToken(tokenFor($sami))->postJson('/api/v1/me/organiser-application', ['name' => 'Rando Sud 2', 'regions' => ['tozeur'], 'experienceYears' => 3])->assertOk();

    expect(OrganiserApplication::query()->where('user_id', $sami->id)->value('referred_by'))->toBe($this->momen->id);
});

it('refuses a code nobody has, and your own', function () {
    $sami = tripReady();

    applyWith($this, $sami, 'NMW-ZZZZZZ')->assertStatus(422)->assertJsonValidationErrors('referralCode');
    applyWith($this, $sami, Reference::forUser($sami->id))->assertStatus(422)->assertJsonValidationErrors('referralCode');
    applyWith($this, $sami, null)->assertOk();
});

it('gives the referrer 4 credits when the new organiser’s first pack is accepted, once', function () {
    $sami = referredOrganiser($this);

    buyPack($this, $sami, creditPack(2)->id)->assertOk();
    acceptLatestPayment();
    buyPack($this, $sami, creditPack(8)->id)->assertOk();
    acceptLatestPayment();

    $referral = CreditEntry::query()->where('organiser_id', $this->momen->id)->where('kind', 'referral')->sole();
    expect($referral->delta)->toBe(4)->and($referral->expires_at)->toBeNull();
    $this->withToken(tokenFor($this->momen))->getJson('/api/v1/me/credits')
        ->assertJsonPath('balance', 4)->assertJsonPath('entries.0.kind', 'referral')->assertJsonPath('entries.0.note', 'Sami');
});

it('gives nothing when the referrer is no longer certified', function () {
    $sami = referredOrganiser($this);
    Organiser::query()->whereKey($this->momen->id)->update(['certified_at' => null]);

    buyPack($this, $sami, creditPack(2)->id)->assertOk();
    acceptLatestPayment();

    expect(CreditEntry::query()->where('kind', 'referral')->count())->toBe(0);
});

it('claims a referral once, even if two packs are accepted at the same moment', function () {
    $sami = referredOrganiser($this);
    $records = app(OrganiserRecords::class);

    expect($records->claimReferral($sami->id))->toBe($this->momen->id)
        ->and($records->claimReferral($sami->id))->toBeNull()
        ->and(OrganiserApplication::query()->where('user_id', $sami->id)->value('referral_paid_at'))->not->toBeNull();
});

it('gives what the team set, and tells the app', function () {
    app(Settings::class)->saveReferralCredits(6);
    $sami = referredOrganiser($this);
    $this->withToken(tokenFor($this->momen))->getJson('/api/v1/me/credits')->assertJsonPath('referralCredits', 6);

    buyPack($this, $sami, creditPack(2)->id)->assertOk();
    acceptLatestPayment();

    expect(CreditEntry::query()->where('kind', 'referral')->sole()->delta)->toBe(6);
});

it('gives nothing while referrals are off', function () {
    app(Settings::class)->saveReferralCredits(0);
    $sami = referredOrganiser($this);

    buyPack($this, $sami, creditPack(2)->id)->assertOk();
    acceptLatestPayment();

    expect(CreditEntry::query()->where('kind', 'referral')->count())->toBe(0);
});
