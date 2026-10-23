<?php

namespace Modules\Centres\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** An exception to the default places for the app. The newest rule covering a night wins. */
final class AllocationRule extends Model
{
    use HasUlids;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['centre_id', 'starts_on', 'ends_on', 'weekdays', 'option_ids', 'places', 'note'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date',
            'weekdays' => 'array', 'option_ids' => 'array', 'places' => 'integer',
        ];
    }
}
