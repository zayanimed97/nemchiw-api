<?php

namespace Modules\Billing\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Services\BillingPresenter;

final class BillingController
{
    public function __construct(private readonly BillingPresenter $presenter) {}

    /** GET /me/billing */
    public function show(Request $request): JsonResponse
    {
        return new JsonResponse($this->presenter->state((string) $request->user()->getAuthIdentifier()));
    }

    /** GET /me/billing/invoices/{id}: one of my invoices, line by line (per trip). */
    public function invoice(Request $request, string $id): JsonResponse
    {
        $invoice = Invoice::query()->whereKey($id)->where('organiser_id', (string) $request->user()->getAuthIdentifier())->firstOrFail();

        return new JsonResponse($this->presenter->detail($invoice));
    }
}
