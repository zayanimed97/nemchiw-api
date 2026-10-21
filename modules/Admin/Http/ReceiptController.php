<?php

namespace Modules\Admin\Http;

use Modules\Billing\Models\Payment;
use Modules\Media\Contracts\ReceiptPhotos;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** An organiser's payment receipt (private), for an admin checking it. */
final class ReceiptController
{
    public function __invoke(string $payment, ReceiptPhotos $receipts): BinaryFileResponse
    {
        $hash = Payment::query()->whereKey($payment)->value('receipt_hash');
        $path = $hash === null ? null : $receipts->path($hash);
        abort_if($path === null, 404);

        return response()->file($path, ['Content-Type' => 'image/webp', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
