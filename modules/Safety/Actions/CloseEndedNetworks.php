<?php

namespace Modules\Safety\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Safety\Contracts\SafetyMessenger;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Services\Contacts;
use Modules\Safety\Services\NetworkState;
use Modules\Safety\Support\MessageHours;

/**
 * When a network's window closes, each contact gets one last line so the silence after it means
 * nothing. Shared paths go at once, statuses and asks 7 days later, message logs after 30 days.
 */
final class CloseEndedNetworks
{
    private const KEEP_STATUSES_DAYS = 7;

    private const KEEP_MESSAGES_DAYS = 30;

    public function __construct(private readonly SafetyMessenger $messenger, private readonly Contacts $contacts) {}

    public function __invoke(): void
    {
        // Nothing goes out unasked overnight: the closing line waits for 07:00.
        $networks = MessageHours::daytime(now()->toImmutable())
            ? SafetyNetwork::query()->where('ends_at', '<=', now())->whereNull('ended_notified_at')->get()
            : [];
        foreach ($networks as $network) {
            $state = NetworkState::load($network, now()->toImmutable());
            // One line per contact, naming everyone they follow on it.
            $byPhone = [];
            foreach ($state->members() as $member) {
                if ($member['userId'] === $network->organiser_id || ($link = $this->contacts->emergencyFor($member['userId'])) === null) {
                    continue;
                }
                $byPhone[$link->phone][] = $member;
            }
            foreach ($byPhone as $phone => $members) {
                $names = implode(', ', array_map(fn ($m) => $m['firstName'], $members));
                $this->messenger->send($phone, $network->kind === 'outing' ? 'ended_outing' : 'ended', SafetyRecipient::localeOf($phone), ['name' => $names], $network->id, $members[0]['userId']);
            }
            $network->forceFill(['ended_notified_at' => now()])->save();
        }

        // A lost hiker's shared path leaves with the network (S.3b): it was only for finding them.
        $ended = SafetyNetwork::query()->where('ends_at', '<=', now())->select('id');
        DB::table('safety_events')->whereIn('network_id', $ended)->where('kind', 9)->delete();

        $old = SafetyNetwork::query()->where('ends_at', '<', now()->subDays(self::KEEP_STATUSES_DAYS))->select('id');
        DB::table('safety_statuses')->whereIn('network_id', $old)->delete();
        DB::table('safety_asks')->whereIn('network_id', $old)->delete();
        SafetyMessage::query()->where('created_at', '<', now()->subDays(self::KEEP_MESSAGES_DAYS))->delete();
    }
}
