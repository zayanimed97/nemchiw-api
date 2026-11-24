<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $date Y-m-d (Tunis)
 * @property string $name
 */
final class PublicHoliday extends Model
{
    protected $table = 'public_holidays';

    protected $primaryKey = 'date';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
