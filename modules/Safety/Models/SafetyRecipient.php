<?php

namespace Modules\Safety\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A WhatsApp number we may write to once it said yes.
 *
 * @property string $phone
 * @property string $state pending, confirmed, declined, stopped
 * @property ?string $locale the contact's own language choice, over the camper's
 * @property ?Carbon $paused_until
 * @property ?Carbon $last_inbound_at
 */
class SafetyRecipient extends Model
{
    protected $primaryKey = 'phone';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['paused_until' => 'datetime', 'last_inbound_at' => 'datetime'];
    }

    /** The language to write to this number in: their own choice, else the camper's for them, else Darija. */
    public static function localeOf(string $phone): string
    {
        return self::query()->find($phone)?->locale
            ?? SafetyLink::query()->where('phone', $phone)->orderBy('id')->value('locale')
            ?? 'ar';
    }
}
