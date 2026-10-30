<?php

namespace Modules\Safety\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Every WhatsApp message in or out, as rendered: the log channel's whole output and the admin's view.
 *
 * @property string $id
 * @property string $phone
 * @property string $direction out, in
 * @property ?string $template
 * @property ?string $locale
 * @property string $body
 * @property ?string $network_id
 * @property ?string $member_user_id
 * @property Carbon $created_at
 */
class SafetyMessage extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    public static function record(string $phone, string $direction, string $body, ?string $template = null, ?string $locale = null, ?string $networkId = null, ?string $memberUserId = null): self
    {
        return self::query()->create([
            'phone' => $phone, 'direction' => $direction, 'body' => $body, 'template' => $template,
            'locale' => $locale, 'network_id' => $networkId, 'member_user_id' => $memberUserId,
        ]);
    }

    /** @param  array<string, string>  $params */
    public static function render(string $template, string $locale, array $params): string
    {
        return __("safety::safety.{$template}", $params, $locale);
    }
}
