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
    /** Meta refuses a template whose body is longer than this. */
    private const MAX_BODY = 1024;

    public function __construct(
        private readonly SafetyMessenger $messenger,
        private readonly UpdateComposer $composer,
        private readonly Contacts $contacts,
    ) {}

    /** @return int messages sent. `$force` sends the evening outside 21:00–22:59 (development). */
    public function __invoke(CarbonImmutable $now, bool $force = false): int
    {
        // Nothing goes out unasked overnight: an arrival seen at 04:40 is told at 07:00, with its time.
        if (! $force && ! MessageHours::daytime($now)) {
            return 0;
        }
        $evening = $force || MessageHours::evening($now);
        $sent = 0;
        foreach (SafetyNetwork::query()->where('ends_at', '>', $now)->where('kind', '!=', 'outing')->get() as $network) {
            $state = NetworkState::load($network, $now);
            // A stay scanned days ahead has no evening to tell about yet.
            $evening = $evening && $now->gte($state->startsAt());
            $sent += $this->tripContact($network, $state, $now, $evening);
            foreach ($this->byContact($network, $state, $now, $sent) as $phone => $userIds) {
                $locale = SafetyRecipient::localeOf($phone);
                if ($state->arrivalDue($userIds) && ! $this->sent($phone, 'arrived', $network->id)) {
                    $sent += $this->sendSplit($phone, fn (array $ids) => $this->composer->arrival($state, $ids, $locale), $userIds, $locale, $network->id);
                }
                if ($evening && ! $this->sent($phone, 'evening', $network->id, MessageHours::startOfDay($now))) {
                    $sent += $this->sendSplit($phone, fn (array $ids) => $this->composer->evening($state, $ids, $locale), $userIds, $locale, $network->id);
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

    /**
     * One message for the contact's people, or as few as fit when it would pass Meta's body limit
     * (a parent following five or six children).
     *
     * @param  callable(list<string>): array{template: string, params: array<string, string>}  $compose
     * @param  list<string>  $userIds
     */
    private function sendSplit(string $phone, callable $compose, array $userIds, string $locale, string $networkId): int
    {
        $message = $compose($userIds);
        if (count($userIds) > 1 && mb_strlen(SafetyMessage::render($message['template'], $locale, $message['params'])) > self::MAX_BODY) {
            $half = intdiv(count($userIds) + 1, 2);

            return $this->sendSplit($phone, $compose, array_slice($userIds, 0, $half), $locale, $networkId)
                + $this->sendSplit($phone, $compose, array_slice($userIds, $half), $locale, $networkId);
        }
        $this->send($phone, $message, $locale, $networkId, $userIds[0]);

        return 1;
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
