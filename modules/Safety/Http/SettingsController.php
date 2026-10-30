<?php

namespace Modules\Safety\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Contracts\People;
use Modules\Safety\Models\SafetyLink;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Models\SafetySetting;

final class SettingsController
{
    public function __construct(private readonly People $people) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->present((string) $request->user()?->getAuthIdentifier()));
    }

    public function update(SettingsRequest $request): JsonResponse
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $setting = SafetySetting::of($userId);
        $setting->fill($request->columns())->save();
        if ($setting->wasChanged('contact_locale')) {
            SafetyLink::query()->where(['user_id' => $userId, 'kind' => 'emergency'])->update(['locale' => $setting->contact_locale]);
        }

        return response()->json($this->present($userId));
    }

    /** @return array<string, mixed> */
    private function present(string $userId): array
    {
        $setting = SafetySetting::of($userId);
        $contact = $this->people->participantDetails($userId)['emergencyContact'] ?? null;

        return [
            'sharing' => $setting->sharing,
            'messageContact' => $setting->message_contact,
            'familiesCanCall' => $setting->families_can_call,
            'contact' => $contact === null ? null : [
                'name' => $contact['name'],
                'phone' => $contact['phone'],
                'locale' => $setting->contact_locale,
                // null until the contact has been asked (set before this feature, never scanned since).
                'state' => SafetyRecipient::query()->find($contact['phone'])?->state,
            ],
        ];
    }
}
