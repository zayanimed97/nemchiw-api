<?php

namespace Modules\Safety\Actions;

use Modules\Identity\Contracts\People;
use Modules\Safety\Models\SafetyLink;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Models\SafetySetting;

/**
 * Keeps a person's emergency contact link in step with their profile. A new number (or one that
 * had stopped updates) has to say yes again before anything but the question is sent.
 */
final class LinkEmergencyContact
{
    public function __construct(private readonly People $people, private readonly OptIn $optIn) {}

    public function __invoke(string $userId): void
    {
        $contact = $this->people->participantDetails($userId)['emergencyContact'] ?? null;
        if ($contact === null) {
            SafetyLink::query()->where(['user_id' => $userId, 'kind' => 'emergency'])->delete();

            return;
        }
        $link = SafetyLink::query()->firstOrNew(['user_id' => $userId, 'kind' => 'emergency', 'subject_id' => '']);
        $isNew = ! $link->exists || $link->phone !== $contact['phone'];
        $link->fill(['phone' => $contact['phone'], 'name' => $contact['name'], 'locale' => SafetySetting::of($userId)->contact_locale])->save();

        $recipient = SafetyRecipient::query()->find($contact['phone']);
        if ($recipient === null || ($isNew && $recipient->state !== 'confirmed') || $recipient->state === 'stopped') {
            SafetyRecipient::query()->updateOrCreate(['phone' => $contact['phone']], ['state' => 'pending', 'paused_until' => null]);
            $firstName = $this->people->publicProfiles([$userId])[$userId]['firstName'] ?? '';
            ($this->optIn)($contact['phone'], (string) $firstName, SafetyRecipient::localeOf($contact['phone']));
        } elseif ($isNew && $recipient->state === 'confirmed') {
            $firstName = $this->people->publicProfiles([$userId])[$userId]['firstName'] ?? '';
            $this->optIn->added($contact['phone'], (string) $firstName, SafetyRecipient::localeOf($contact['phone']));
        }
    }
}
