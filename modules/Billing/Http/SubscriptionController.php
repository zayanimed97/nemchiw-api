<?php

namespace Modules\Billing\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Actions\SendPayment;
use Modules\Billing\Contracts\CentreSubscriptions;
use Modules\Billing\Models\Payment;
use Modules\Billing\Services\Settings;
use Modules\Billing\Support\Reference;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Support\Iso;

final class SubscriptionController
{
    public function __construct(
        private readonly CentreManagers $managers,
        private readonly CentreSubscriptions $subscriptions,
        private readonly Settings $settings,
    ) {}

    /** GET /me/centre/subscription */
    public function show(Request $request): JsonResponse
    {
        return new JsonResponse($this->state((string) $request->user()->getAuthIdentifier()));
    }

    /** POST /me/centre/subscription/payments {months, receipt} */
    public function renew(Request $request, SendPayment $send): JsonResponse
    {
        $request->validate(['months' => ['required', 'integer'], 'receipt' => ['required', 'file', 'max:10240']]);
        $userId = (string) $request->user()->getAuthIdentifier();
        $send->renew($userId, (int) $request->input('months'), (string) file_get_contents($request->file('receipt')->getRealPath()));

        return new JsonResponse($this->state($userId));
    }

    /** @return array<string, mixed> */
    private function state(string $userId): array
    {
        $centreId = $this->managers->centreOf($userId);
        if ($centreId === null) {
            throw new ApiException(ApiErrorCode::NotCentreManager, 'Only a centre manager has a subscription');
        }
        $latest = Payment::query()->where('organiser_id', $userId)->where('kind', Payment::SUBSCRIPTION)
            ->orderByDesc('created_at')->orderByDesc('id')->first();
        $settings = $this->settings->get();

        return [
            'until' => $this->subscriptions->untilOf($centreId),
            'active' => $this->subscriptions->isActive($centreId),
            'options' => DB::table('subscription_options')->orderBy('months')->get()
                ->map(fn ($o) => ['months' => (int) $o->months, 'priceMillimes' => (int) $o->price_millimes])->all(),
            'pending' => $latest !== null && in_array($latest->status, [Payment::PENDING, Payment::REJECTED], true) ? [
                'id' => $latest->id, 'months' => (int) $latest->months, 'priceMillimes' => $latest->price_millimes,
                'sentAt' => Iso::format($latest->created_at), 'status' => $latest->status, 'reason' => $latest->reason,
            ] : null,
            'reference' => Reference::forUser($userId),
            'account' => $settings['rib'] !== null && $settings['holderName'] !== null
                ? ['rib' => $settings['rib'], 'holderName' => $settings['holderName']] : null,
            'serverTime' => Iso::format(now()),
        ];
    }
}
