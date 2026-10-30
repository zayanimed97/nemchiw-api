<?php

namespace Modules\Safety\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Modules\Safety\Contracts\SafetyMessenger;
use Modules\Safety\Models\SafetyLink;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Models\SafetySetting;
use Modules\Safety\Services\Contacts;
use Modules\Safety\Services\NetworkState;
use Modules\Safety\Services\UpdateComposer;
use Modules\Shared\Events\SafetyRoundRequested;

/**
 * "Update" from a contact, at any hour: the latest we hold at once, then a fresh one if a phone in
 * the group answers the round within 3 minutes.
 */
final class AnswerAsks
{
    private const FRESH_WITHIN_MINUTES = 3;

    public function __construct(
        private readonly SafetyMessenger $messenger,
        private readonly UpdateComposer $composer,
        private readonly Contacts $contacts,
    ) {}

    public function ask(string $phone): void
    {
        $locale = SafetyRecipient::localeOf($phone);
        $recipient = SafetyRecipient::query()->find($phone);
        if ($recipient === null || $recipient->state !== 'confirmed') {
            $this->reply($phone, 'not_confirmed_reply', $locale);

            return;
        }
        $now = CarbonImmutable::now();
        $userIds = SafetyLink::query()->where(['phone' => $phone, 'kind' => 'emergency'])->pluck('user_id');
        $memberships = SafetyMember::query()->whereIn('user_id', $userIds)
            ->whereIn('network_id', SafetyNetwork::query()->where('ends_at', '>', $now)->select('id'))->get();
        $answered = 0;
        $withheld = 0;
        foreach ($memberships->groupBy('network_id') as $networkId => $members) {
            $network = SafetyNetwork::query()->findOrFail($networkId);
            $state = NetworkState::load($network, $now);
            foreach ($members as $member) {
                if ($member->user_id === $network->organiser_id) {
                    continue;
                }
                // The camper's choices hold at any hour: no update, no position.
                if (! $this->mayTell($state, $member->user_id)) {
                    $withheld++;

                    continue;
                }
                $message = $this->composer->forMember($state, $member->user_id, $locale);
                $this->messenger->send($phone, $message['template'], $locale, $message['params'], $network->id, $member->user_id);
                $network->getConnection()->table('safety_asks')->insert([
                    'id' => strtolower((string) Str::ulid()), 'phone' => $phone, 'network_id' => $network->id,
                    'member_user_id' => $member->user_id, 'asked_at' => now(),
                ]);
                $answered++;
            }
            $withData = collect($state->members())
                ->filter(fn ($m) => ($s = $state->member($m['userId'])) !== null && $s['hasData'] && $s['heardAt'] !== null
                    && $s['heardAt']->gte($now->subMinutes(NetworkState::REACHABLE_MINUTES)))
                ->pluck('userId')->values()->all();
            if ($withData !== []) {
                event(new SafetyRoundRequested($network->id, $withData));
            }
        }
        // A trip contact asking gets the group summary of each running trip they are the contact of.
        $tripIds = SafetyLink::query()->where(['phone' => $phone, 'kind' => 'trip_contact'])->pluck('subject_id');
        foreach (SafetyNetwork::query()->where('kind', 'trip')->whereIn('subject_id', $tripIds)->where('ends_at', '>', $now)->get() as $network) {
            $summary = $this->composer->forGroup(NetworkState::load($network, $now), $locale);
            $this->messenger->send($phone, $summary['template'], $locale, $summary['params'], $network->id);
            $answered++;
        }
        if ($answered === 0) {
            $this->reply($phone, $withheld > 0 ? 'nothing_to_share_reply' : 'no_trip_reply', $locale);
        }
    }

    /** A phone uploaded: answer the asks still waiting on a member who just got newer. @param  list<int>  $newerIndexes */
    public function afterUpload(SafetyNetwork $network, array $newerIndexes): void
    {
        if ($newerIndexes === []) {
            return;
        }
        $userIds = SafetyMember::query()->where('network_id', $network->id)->whereIn('member_index', $newerIndexes)->pluck('user_id');
        $asks = $network->getConnection()->table('safety_asks')
            ->where('network_id', $network->id)->whereNull('answered_at')
            ->where('asked_at', '>=', now()->subMinutes(self::FRESH_WITHIN_MINUTES))
            ->whereIn('member_user_id', $userIds)->get();
        if ($asks->isEmpty()) {
            return;
        }
        $state = NetworkState::load($network, CarbonImmutable::now());
        foreach ($asks as $ask) {
            if (! $this->mayTell($state, $ask->member_user_id)) {
                continue;
            }
            $locale = SafetyRecipient::localeOf($ask->phone);
            $message = $this->composer->fresh($state, $ask->member_user_id, $locale);
            $this->messenger->send($ask->phone, $message['template'], $locale, $message['params'], $network->id, $ask->member_user_id);
        }
        $network->getConnection()->table('safety_asks')->whereIn('id', $asks->pluck('id'))->update(['answered_at' => now()]);
    }

    private function mayTell(NetworkState $state, string $userId): bool
    {
        return SafetySetting::of($userId)->message_contact && ! $this->contacts->sharingOff($userId, $state->member($userId));
    }

    private function reply(string $phone, string $key, string $locale): void
    {
        $this->messenger->send($phone, 'reply', $locale, ['text' => __("safety::safety.{$key}", [], $locale)]);
    }
}
