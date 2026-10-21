<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $organiser_id
 * @property string $month
 * @property int $campers
 * @property int $total_millimes
 * @property string $status
 * @property string $reference
 * @property Carbon $due_at
 * @property ?Carbon $reminded_at
 * @property ?Carbon $paid_at
 * @property ?string $paid_by
 */
final class Invoice extends Model
{
    use HasUlids;

    public const OPEN = 'open';

    public const PAID = 'paid';

    protected $table = 'billing_invoices';

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'reminded_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    /** @return HasMany<BillingLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BillingLine::class, 'invoice_id');
    }
}
