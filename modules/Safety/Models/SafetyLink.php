<?php

namespace Modules\Safety\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Who gets a person's updates: their emergency contact, or a trip's contact (set by the organiser,
 * `subject_id` = the trip).
 *
 * @property int $id
 * @property string $user_id
 * @property string $phone
 * @property string $name
 * @property string $kind emergency, trip_contact
 * @property string $subject_id
 * @property string $locale ar, fr, en
 */
class SafetyLink extends Model
{
    protected $guarded = [];
}
