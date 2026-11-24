<?php

namespace Modules\Billing\Support;

use Modules\Billing\Models\Payment;

/** The reference written on the transfer: NMW-C-K7Q2PD for credits, NMW-S-… for a subscription. */
final class Reference
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function make(string $prefix): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $reference = 'NMW-'.$prefix.'-'.$code;
        } while (Payment::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
