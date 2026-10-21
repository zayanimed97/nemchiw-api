<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $organiser_id
 * @property string $trip_id
 * @property string $request_id
 * @property string $user_id
 * @property int $price_tnd
 * @property int $fee_bps
 * @property int $fee_millimes
 * @property string $month
 * @property Carbon $scanned_at
 * @property ?string $invoice_id
 * @property ?Carbon $voided_at
 * @property ?string $void_reason
 */
final class BillingLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return ['scanned_at' => 'datetime', 'voided_at' => 'datetime'];
    }
}
