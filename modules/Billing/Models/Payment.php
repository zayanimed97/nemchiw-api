<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A receipt sent for something chosen first: a pack of credits, or months of a centre's
 * subscription. What it buys and its price are frozen when it is sent.
 *
 * @property string $id
 * @property string $organiser_id the payer (an organiser, or a centre's manager)
 * @property string $kind credits | subscription
 * @property ?string $pack_id
 * @property ?int $credits
 * @property ?int $months
 * @property ?string $centre_id
 * @property int $price_millimes
 * @property ?string $reference
 * @property string $receipt_hash
 * @property string $status
 * @property ?string $reason
 * @property ?Carbon $decided_at
 * @property ?string $decided_by
 * @property Carbon $created_at
 */
final class Payment extends Model
{
    use HasUlids;

    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const REPLACED = 'replaced';

    public const CREDITS = 'credits';

    public const SUBSCRIPTION = 'subscription';

    protected $table = 'billing_payments';

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'credits' => 'integer', 'months' => 'integer', 'price_millimes' => 'integer'];
    }
}
