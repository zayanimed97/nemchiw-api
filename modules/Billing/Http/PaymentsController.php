<?php

namespace Modules\Billing\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Billing\Actions\SendPayment;
use Modules\Billing\Services\BillingPresenter;

final class PaymentsController
{
    /** POST /me/billing/payments {receipt}: a screenshot or a photo of the bank slip. */
    public function store(Request $request, SendPayment $send, BillingPresenter $presenter): JsonResponse
    {
        $request->validate(['receipt' => ['required', 'file', 'max:10240']]);
        $organiserId = (string) $request->user()->getAuthIdentifier();
        $send($organiserId, (string) file_get_contents($request->file('receipt')->getRealPath()));

        return new JsonResponse($presenter->state($organiserId));
    }
}
