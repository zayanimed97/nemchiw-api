<?php

namespace Modules\Centres\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Something to rent or eat. A null price is "to order", a null stock is unlimited. */
final class CentreExtra extends Model
{
    use HasUlids, SoftDeletes;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['centre_id', 'name', 'price_tnd', 'per', 'stock', 'position'];

    protected function casts(): array
    {
        return ['name' => 'array', 'price_tnd' => 'integer', 'stock' => 'integer', 'position' => 'integer'];
    }
}
