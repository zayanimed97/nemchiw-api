<?php

namespace Modules\Centres\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A way to sleep at a centre: an area priced per person, or a unit (cabin) priced whole. */
final class StayOption extends Model
{
    use HasUlids, SoftDeletes;

    public const PERSON = 'person';

    public const UNIT = 'unit';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['centre_id', 'name', 'included', 'unit', 'capacity', 'price_tnd', 'default_allocation', 'breakfast_included', 'position'];

    protected function casts(): array
    {
        return [
            'name' => 'array', 'included' => 'array', 'capacity' => 'integer', 'price_tnd' => 'integer',
            'default_allocation' => 'integer', 'breakfast_included' => 'boolean', 'position' => 'integer',
        ];
    }
}
