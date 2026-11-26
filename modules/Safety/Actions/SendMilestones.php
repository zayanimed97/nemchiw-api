<?php

namespace Modules\Safety\Actions;

use Carbon\CarbonImmutable;
use Modules\Safety\Contracts\SafetyMessenger;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Services\Contacts;
use Modules\Safety\Services\NetworkState;
use Modules\Safety\Services\UpdateComposer;
use Modules\Safety\Support\MessageHours;

/**
 * The scheduled WhatsApp messages, every 5 minutes: one when a contact's people arrive (within
 * 3 km of the place, or an hour after the start) and one at 21:00 each evening. One message per
 * contact, naming each of their people. Nothing is ever sent *because* someone went quiet or
 * hasn't arrived: the fallback says what is known. Outings get none (danger, solved, ended and
 * "update" only). What was sent is read back from `safety_messages`.
 */
final class SendMilestones
{
    public function __construct(
        private readonly SafetyMessenger $messenger,
        private readonly UpdateComposer $composer,
        private readonly Contacts $contacts,
    ) {}

    /** @return int messages sent. `$force` sends the evening outside 21:00–22:59 (development). */
    public function __invoke(CarbonImmutable $now, bool $force = false): int
    {
        $evening = $force || MessageHours::evening($now);
        $sent = 0;
        foreach (SafetyNetwork::query()->where('ends_at', '>', $now)->where('kind', '!=', 'outing')->get() as $network) {
            $state = NetworkState::load($network, $now);
            $sent += $this->tripContact($network, $state, $now, $evening);
            foreach ($this->byContact($network, $state, $now, $sent) as $phone => $userIds) {
                $locale = SafetyRecipient::localeOf($phone);
                if ($state->arrivalDue($userIds) && ! $this->sent($phone, 'arrived', $network->id)) {
                    $this->send($phone, $this->composer->arrival($state, $userIds, $locale), $locale, $network->id, $userIds[0]);
                    $sent++;
                }
                if ($evening && ! $this->sent($phone, 'evening', $network->id, MessageHours::startOfDay($now))) {
                    $this->send($phone, $this->composer->evening($state, $userIds, $locale), $locale, $network->id, $userIds[0]);
                    $sent++;
                }
            }
        }

        return $sent;
    }

    /**
     * Members (never the organiser) grouped by their contact's number, in member order. A member
     * with sharing off is left out; their contact is told so once instead.
     *
     * @return array<string, list<string>>
     */
    private function byContact(SafetyNetwork $network, NetworkState $state, CarbonImmutable $now, int &$sent): array
    {
        $groups = [];
        foreach ($state->members() as $member) {
            if ($member['userId'] === $network->organiser_id || ($link = $this->contacts->emergencyFor($member['userId'], $now)) === null) {
                continue;
            }
            if ($this->contacts->sharingOff($member['userId'], $state->member($member['userId']))) {
                if (! $this->contacts->alreadySent($link->phone, 'sharing_off', $network->id, $member['userId'])) {
                    $this->messenger->send($link->phone, 'sharing_off', SafetyRecipient::localeOf($link->phone), ['name' => $member['firstName']], $network->id, $member['userId']);
                    $sent++;
                }

                continue;
            }
            $groups[$link->phone][] = $member['userId'];
        }

        return $groups;
    }

    /** The trip's base contact: the group's arrival and the evening summary. */
    private function tripContact(SafetyNetwork $network, NetworkState $state, CarbonImmutable $now, bool $evening): int
    {
        $base = $network->kind === 'trip' ? $this->contacts->tripContactFor($network->subject_id, $now) : null;
        if ($base === null) {
            return 0;
        }
        $locale = SafetyRecipient::localeOf($base->phone);
        $campers = array_values(array_map(fn ($m) => $m['userId'], array_filter($state->members(), fn ($m) => $m['userId'] !== $network->organiser_id)));
        $sent = 0;
        if ($state->arrivalDue($campers) && ! $this->sent($base->phone, 'group_arrived', $network->id)) {
            $this->send($base->phone, $this->composer->groupArrival($state, $locale), $locale, $network->id);
            $sent++;
        }
        if ($evening && ! $this->sent($base->phone, 'group_evening', $network->id, MessageHours::startOfDay($now))) {
            $this->send($base->phone, $this->composer->groupEvening($state, $locale), $locale, $network->id);
            $sent++;
        }

        return $sent;
    }

    private function sent(string $phone, string $template, string $networkId, ?CarbonImmutable $since = null): bool
    {
        return SafetyMessage::query()->where(['phone' => $phone, 'template' => $template, 'network_id' => $networkId])
            ->when($since !== null, fn ($q) => $q->where('created_at', '>=', $since))
            ->exists();
    }

    /** @param  array{template: string, params: array<string, string>}  $message */
    private function send(string $phone, array $message, string $locale, string $networkId, ?string $userId = null): void
    {
        $this->messenger->send($phone, $message['template'], $locale, $message['params'], $networkId, $userId);
    }
}
