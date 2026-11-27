<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line of an organiser's credits. See the migration for which rows are lots.
 *
 * @property string $id
 * @property string $organiser_id
 * @property string $kind
 * @property int $delta
 * @property ?int $remaining
 * @property ?Carbon $expires_at
 * @property ?string $trip_id
 * @property ?string $refund_reason
 * @property ?string $payment_id
 * @property ?string $note
 * @property ?string $admin_id
 * @property Carbon $created_at
 */
final class CreditEntry extends Model
{
    use HasUlids;

    public const KINDS = ['trial', 'purchase', 'referral', 'grant', 'spend', 'refund', 'adjust', 'expire'];

    public const UPDATED_AT = null;

    protected $table = 'credit_entries';

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return ['delta' => 'integer', 'remaining' => 'integer', 'expires_at' => 'datetime'];
    }
}
