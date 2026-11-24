<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Modules\Billing\Actions\Tick;
use Modules\Billing\Services\CreditLedger;
use Modules\Shared\Events\CreditsExpiring;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-11-27T10:00:00Z')));

it('warns once, 14 days before a lot expires', function () {
    Event::fake([CreditsExpiring::class]);
    app(CreditLedger::class)->grant('01kexampleorganiser000000a', 4, 'purchase', CarbonImmutable::parse('2026-12-12T10:00:00Z'), null, null, null);

    app(Tick::class)();
    Event::assertNotDispatched(CreditsExpiring::class);

    $this->travelTo(CarbonImmutable::parse('2026-11-28T11:00:00Z'));
    app(Tick::class)();
    app(Tick::class)();

    Event::assertDispatchedTimes(CreditsExpiring::class, 1);
    Event::assertDispatched(CreditsExpiring::class, fn (CreditsExpiring $e) => $e->credits === 4 && $e->expiresAt === '2026-12-12T10:00:00.000Z');
});

it('expires lots past their date', function () {
    app(CreditLedger::class)->grant('01kexampleorganiser000000a', 4, 'purchase', CarbonImmutable::parse('2026-11-28T10:00:00Z'), null, null, null);
    $this->travelTo(CarbonImmutable::parse('2026-11-29T10:00:00Z'));

    expect(app(Tick::class)()['expired'])->toBe(1)
        ->and(app(CreditLedger::class)->balance('01kexampleorganiser000000a'))->toBe(0);
});
