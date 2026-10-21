<?php

use Illuminate\Support\Str;
use Modules\Billing\Contracts\BillingStanding;

beforeEach(fn () => $this->organiser = strtolower((string) Str::ulid()));

function overdue(string $id): bool
{
    return app(BillingStanding::class)->isOverdue($id);
}

it('is not overdue before the 8th', function () {
    openInvoice($this->organiser);
    $this->travelTo('2026-04-07 22:59:00');

    expect(overdue($this->organiser))->toBeFalse()->and(app(BillingStanding::class)->overdueOrganiserIds())->toBe([]);
});

it('is overdue after due_at with no payment', function () {
    openInvoice($this->organiser);
    $this->travelTo('2026-04-07 23:00:01');

    expect(overdue($this->organiser))->toBeTrue()->and(app(BillingStanding::class)->overdueOrganiserIds())->toBe([$this->organiser]);
});

it('is not overdue while a pending payment covers the invoice', function () {
    paymentFor($this->organiser, [openInvoice($this->organiser)]);
    $this->travelTo('2026-04-09 10:00:00');

    expect(overdue($this->organiser))->toBeFalse();
});

it('is overdue again after a rejection past due_at', function () {
    paymentFor($this->organiser, [openInvoice($this->organiser)], 'rejected');
    $this->travelTo('2026-04-09 10:00:00');

    expect(overdue($this->organiser))->toBeTrue();
});

it('is overdue for an invoice issued after the waiting payment was sent', function () {
    paymentFor($this->organiser, [openInvoice($this->organiser, '2026-02', 52000, '2026-03-07 23:00:00.000')]);
    openInvoice($this->organiser, '2026-03');
    $this->travelTo('2026-04-09 10:00:00');

    expect(overdue($this->organiser))->toBeTrue();
});

it('is not overdue once paid', function () {
    openInvoice($this->organiser)->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
    $this->travelTo('2026-04-09 10:00:00');

    expect(overdue($this->organiser))->toBeFalse();
});
