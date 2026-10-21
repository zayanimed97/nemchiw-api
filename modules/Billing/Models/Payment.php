<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $organiser_id
 * @property int $amount_millimes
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

    protected $table = 'billing_payments';

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsToMany<Invoice, $this> */
    public function invoices(): BelongsToMany
    {
        return $this->belongsToMany(Invoice::class, 'billing_payment_invoice', 'payment_id', 'invoice_id');
    }
}
