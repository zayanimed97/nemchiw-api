<?php

namespace Modules\Billing\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Billing\Actions\SendPayment;

final class PaymentsController
{
    /** POST /me/billing/payments {receipt}: a screenshot or a photo of the bank slip. */
    public function store(Request $request, SendPayment $send): JsonResponse
    {
        $request->validate(['receipt' => ['required', 'file', 'max:10240']]);
        $payment = $send((string) $request->user()->getAuthIdentifier(), (string) file_get_contents($request->file('receipt')->getRealPath()));

        return new JsonResponse(['paymentId' => $payment->id]);
    }
}
