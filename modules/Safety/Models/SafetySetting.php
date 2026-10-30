<?php

namespace Modules\Safety\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One person's safety choices. No row = the defaults: sharing and messages on, the families
 * question unanswered, the contact written to in Darija.
 *
 * @property string $user_id
 * @property bool $sharing
 * @property bool $message_contact
 * @property ?bool $families_can_call
 * @property string $contact_locale ar, fr, en
 */
class SafetySetting extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $attributes = ['sharing' => true, 'message_contact' => true, 'families_can_call' => null, 'contact_locale' => 'ar'];

    protected function casts(): array
    {
        return ['sharing' => 'boolean', 'message_contact' => 'boolean', 'families_can_call' => 'boolean'];
    }

    public static function of(string $userId): self
    {
        return self::query()->find($userId) ?? new self(['user_id' => $userId]);
    }
}
