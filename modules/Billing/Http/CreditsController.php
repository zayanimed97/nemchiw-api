<?php

namespace Modules\Billing\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Billing\Actions\SendPayment;
use Modules\Billing\Services\CreditsPresenter;

final class CreditsController
{
    public function __construct(private readonly CreditsPresenter $presenter) {}

    /** GET /me/credits */
    public function show(Request $request): JsonResponse
    {
        return new JsonResponse($this->presenter->state((string) $request->user()->getAuthIdentifier()));
    }

    /** POST /me/credits/purchases {packId, receipt}: a screenshot or a photo of the bank slip. */
    public function buy(Request $request, SendPayment $send): JsonResponse
    {
        $request->validate(['packId' => ['required', 'string', 'max:26'], 'receipt' => ['required', 'file', 'max:10240']]);
        $userId = (string) $request->user()->getAuthIdentifier();
        $send->buyCredits($userId, (string) $request->input('packId'), (string) file_get_contents($request->file('receipt')->getRealPath()));

        return new JsonResponse($this->presenter->state($userId));
    }
}
