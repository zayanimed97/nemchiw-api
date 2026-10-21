<?php

namespace Modules\Billing\Support;

use Illuminate\Support\Facades\DB;

/** The reference an organiser writes on the transfer: NMW-2026-03-K7Q2PD. */
final class Reference
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function make(string $month): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $reference = 'NMW-'.$month.'-'.$code;
        } while (DB::table('billing_invoices')->where('reference', $reference)->exists());

        return $reference;
    }
}
