<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $credits
 * @property int $price_millimes
 * @property int $position
 * @property bool $active
 */
final class CreditPack extends Model
{
    use HasUlids;

    protected $table = 'credit_packs';

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return ['credits' => 'integer', 'price_millimes' => 'integer', 'position' => 'integer', 'active' => 'boolean'];
    }
}
