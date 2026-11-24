<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Modules\Billing\Contracts\CreditGrants;
use Modules\Billing\Contracts\TripCredits;
use Modules\Billing\Models\CreditEntry;
use Modules\Billing\Models\CreditPack;
use Modules\Billing\Services\CreditLedger;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

function ledger(): CreditLedger
{
    return app(CreditLedger::class);
}

function someId(): string
{
    return strtolower((string) Str::ulid());
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01T10:00:00Z'));
    $this->org = someId();
});

it('is the TripCredits contract', function () {
    expect(app(TripCredits::class))->toBeInstanceOf(CreditLedger::class);
});

it('spends from the lot that expires first, then never-expiring lots', function () {
    $trial = ledger()->grant($this->org, 10, 'trial', null, null, null, null);
    $bought = ledger()->grant($this->org, 8, 'purchase', CarbonImmutable::now()->addMonths(2), null, null, null);

    ledger()->spend($this->org, someId(), 4, 'Weekend camping');

    expect($bought->refresh()->remaining)->toBe(4)
        ->and($trial->refresh()->remaining)->toBe(10)
        ->and(ledger()->balance($this->org))->toBe(14);

    ledger()->spend($this->org, someId(), 6, 'Long trip');
    expect($bought->refresh()->remaining)->toBe(0)->and($trial->refresh()->remaining)->toBe(8);
});

it('refuses a spend above the balance with needed and balance', function () {
    ledger()->grant($this->org, 2, 'grant', null, 'Welcome', 'admin', null);

    try {
        ledger()->spend($this->org, someId(), 4, 'Weekend camping');
        $this->fail('expected not_enough_credits');
    } catch (ApiException $e) {
        expect($e->error)->toBe(ApiErrorCode::NotEnoughCredits)
            ->and($e->details)->toBe(['needed' => 4, 'balance' => 2]);
    }
    expect(CreditEntry::query()->where('kind', 'spend')->count())->toBe(0)
        ->and(ledger()->balance($this->org))->toBe(2);
});

it('refuses a spend that a concurrent spend already used', function () {
    ledger()->grant($this->org, 4, 'trial', null, null, null, null);
    ledger()->spend($this->org, someId(), 4, 'First');

    expect(fn () => ledger()->spend($this->org, someId(), 4, 'Second'))->toThrow(ApiException::class)
        ->and(ledger()->balance($this->org))->toBe(0);
});

it('does not count expired lots in the balance', function () {
    ledger()->grant($this->org, 8, 'purchase', CarbonImmutable::now()->addDay(), null, null, null);
    $this->travel(2)->days();

    expect(ledger()->balance($this->org))->toBe(0);
});

it('refunds into the lots it took from', function () {
    $trial = ledger()->grant($this->org, 10, 'trial', null, null, null, null);
    $trip = someId();
    ledger()->spend($this->org, $trip, 4, 'Weekend camping');

    expect(ledger()->refund($this->org, $trip, 'none_accepted'))->toBe(4)
        ->and($trial->refresh()->remaining)->toBe(10)
        ->and(ledger()->spentOn($trip))->toBe(0)
        ->and(ledger()->refund($this->org, $trip, 'none_accepted'))->toBe(0);
    $refund = CreditEntry::query()->where('kind', 'refund')->sole();
    expect($refund->delta)->toBe(4)->and($refund->refund_reason)->toBe('none_accepted')->and($refund->trip_id)->toBe($trip);
});

it('refunds an expired lot as a new lot expiring in 30 days', function () {
    ledger()->grant($this->org, 4, 'purchase', CarbonImmutable::now()->addDays(3), null, null, null);
    $trip = someId();
    ledger()->spend($this->org, $trip, 4, 'Weekend camping');
    $this->travel(5)->days();

    expect(ledger()->refund($this->org, $trip, 'weather'))->toBe(4)
        ->and(ledger()->balance($this->org))->toBe(4);
    $refund = CreditEntry::query()->where('kind', 'refund')->sole();
    expect($refund->remaining)->toBe(4)
        ->and($refund->expires_at->toIso8601String())->toBe(CarbonImmutable::now()->addDays(30)->toIso8601String());
});

it('settles a date change both ways', function () {
    ledger()->grant($this->org, 10, 'trial', null, null, null, null);
    $trip = someId();
    ledger()->spend($this->org, $trip, 4, 'Sat–Sun');

    expect(ledger()->settle($this->org, $trip, 3, 'Fri–Sat'))->toBe(-1)
        ->and(ledger()->spentOn($trip))->toBe(3)
        ->and(ledger()->balance($this->org))->toBe(7)
        ->and(ledger()->settle($this->org, $trip, 5, 'Fri–Sun'))->toBe(2)
        ->and(ledger()->spentOn($trip))->toBe(5)
        ->and(ledger()->balance($this->org))->toBe(5)
        ->and(ledger()->settle($this->org, $trip, 5, 'same'))->toBe(0);
});

it('refuses a date change the balance cannot pay and changes nothing', function () {
    ledger()->grant($this->org, 4, 'trial', null, null, null, null);
    $trip = someId();
    ledger()->spend($this->org, $trip, 4, 'Sat–Sun');

    expect(fn () => ledger()->settle($this->org, $trip, 5, 'Fri–Sun'))->toThrow(ApiException::class)
        ->and(ledger()->spentOn($trip))->toBe(4);
});

it('expires due lots once', function () {
    $lot = ledger()->grant($this->org, 8, 'purchase', CarbonImmutable::now()->addDay(), null, null, null);
    ledger()->spend($this->org, someId(), 3, 'Hike');
    $this->travel(2)->days();

    expect(ledger()->expireDue(CarbonImmutable::now()))->toBe(1)
        ->and(ledger()->expireDue(CarbonImmutable::now()))->toBe(0)
        ->and($lot->refresh()->remaining)->toBe(0);
    expect(CreditEntry::query()->where('kind', 'expire')->sole()->delta)->toBe(-5);
});

it('adjusts both ways and never below zero', function () {
    ledger()->grant($this->org, 3, 'grant', null, null, 'admin', null);

    ledger()->adjust($this->org, 2, 'Goodwill', 'admin');
    expect(ledger()->balance($this->org))->toBe(5);
    ledger()->adjust($this->org, -4, 'Mistake', 'admin');
    expect(ledger()->balance($this->org))->toBe(1)
        ->and(fn () => ledger()->adjust($this->org, -2, 'Too much', 'admin'))->toThrow(ApiException::class);
});

it('grants the trial of 10 never-expiring credits', function () {
    app(CreditGrants::class)->trial($this->org, 'admin');

    $lot = CreditEntry::query()->sole();
    expect($lot->kind)->toBe('trial')->and($lot->remaining)->toBe(10)->and($lot->expires_at)->toBeNull();
});

it('seeds the launch packs', function () {
    expect(CreditPack::query()->orderBy('position')->get(['credits', 'price_millimes'])->toArray())->toBe([
        ['credits' => 2, 'price_millimes' => 50000],
        ['credits' => 8, 'price_millimes' => 180000],
        ['credits' => 20, 'price_millimes' => 400000],
    ]);
});
