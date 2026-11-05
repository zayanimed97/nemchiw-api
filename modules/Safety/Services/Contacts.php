<?php

namespace Modules\Safety\Services;

use Carbon\CarbonImmutable;
use Modules\Safety\Models\SafetyLink;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Models\SafetySetting;

/** Who may be written to about a member, and what is true about that member's sharing. */
final class Contacts
{
    /** The member's emergency contact, if they said yes, aren't paused and the member wants messages. */
    public function emergencyFor(string $userId, ?CarbonImmutable $at = null): ?SafetyLink
    {
        $setting = SafetySetting::of($userId);
        if (! $setting->message_contact) {
            return null;
        }
        $link = SafetyLink::query()->where(['user_id' => $userId, 'kind' => 'emergency'])->first();
        $recipient = $link === null ? null : SafetyRecipient::query()->find($link->phone);

        return $recipient !== null && $recipient->state === 'confirmed' && ($recipient->paused_until === null || $recipient->paused_until->lte($at ?? now()))
            ? $link
            : null;
    }

    /**
     * For a danger alarm: the emergency contact as long as they said yes and didn't stop. Pause,
     * the hours and the member's hourly-messages switch don't apply to a person in danger.
     */
    public function emergencyForAlarm(string $userId): ?SafetyLink
    {
        $link = SafetyLink::query()->where(['user_id' => $userId, 'kind' => 'emergency'])->first();

        return $link !== null && SafetyRecipient::query()->find($link->phone)?->state === 'confirmed' ? $link : null;
    }

    /** The trip's base contact for a danger alarm: said yes, not stopped; pause doesn't apply. */
    public function tripContactForAlarm(string $tripId): ?SafetyLink
    {
        $link = SafetyLink::query()->where(['kind' => 'trip_contact', 'subject_id' => $tripId])->first();

        return $link !== null && SafetyRecipient::query()->find($link->phone)?->state === 'confirmed' ? $link : null;
    }

    /** Turned off in settings, or their phone said so in its last status. */
    public function sharingOff(string $userId, ?array $member): bool
    {
        return ! SafetySetting::of($userId)->sharing || (bool) ($member['sharingOff'] ?? false);
    }

    /** Whether this contact already got a template about this member on this network. */
    public function alreadySent(string $phone, string $template, string $networkId, string $userId): bool
    {
        return SafetyMessage::query()->where(['phone' => $phone, 'template' => $template, 'network_id' => $networkId, 'member_user_id' => $userId])->exists();
    }

    /** The trip's base contact, if the organiser named one and they said yes and aren't paused. */
    public function tripContactFor(string $tripId, ?CarbonImmutable $at = null): ?SafetyLink
    {
        $link = SafetyLink::query()->where(['kind' => 'trip_contact', 'subject_id' => $tripId])->first();
        $recipient = $link === null ? null : SafetyRecipient::query()->find($link->phone);

        return $recipient !== null && $recipient->state === 'confirmed' && ($recipient->paused_until === null || $recipient->paused_until->lte($at ?? now()))
            ? $link
            : null;
    }
}
