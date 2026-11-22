<?php

namespace Modules\Safety\Actions;

use Carbon\CarbonImmutable;
use Modules\Safety\Contracts\SafetyMessenger;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Services\Contacts;
use Modules\Safety\Services\NetworkState;
use Modules\Safety\Services\UpdateComposer;

/**
 * The hourly update, 07:00 to 23:00 Tunis: one message per member of a running network to their
 * emergency contact. Nothing is ever sent *because* someone went quiet: everyone gets the same
 * message every hour, quiet or not.
 */
final class SendHourly
{
    public function __construct(
        private readonly SafetyMessenger $messenger,
        private readonly UpdateComposer $composer,
        private readonly Contacts $contacts,
    ) {}

    /** @return int messages sent */
    public function __invoke(CarbonImmutable $now, bool $force = false): int
    {
        if (! $force && ! self::inHours($now)) {
            return 0;
        }
        $sent = 0;
        // Outings (S.4) get no hourly message: danger, solved, ended and "update" only.
        foreach (SafetyNetwork::query()->where('ends_at', '>', $now)->where('kind', '!=', 'outing')->get() as $network) {
            $state = NetworkState::load($network, $now);
            $base = $network->kind === 'trip' ? $this->contacts->tripContactFor($network->subject_id, $now) : null;
            if ($base !== null) {
                $locale = SafetyRecipient::localeOf($base->phone);
                $summary = $this->composer->forGroup($state, $locale);
                $this->messenger->send($base->phone, $summary['template'], $locale, $summary['params'], $network->id);
                $sent++;
            }
            foreach ($state->members() as $member) {
                if ($member['userId'] === $network->organiser_id) {
                    continue;
                }
                $link = $this->contacts->emergencyFor($member['userId'], $now);
                if ($link === null) {
                    continue;
                }
                $locale = SafetyRecipient::localeOf($link->phone);
                if ($this->contacts->sharingOff($member['userId'], $state->member($member['userId']))) {
                    if (! $this->contacts->alreadySent($link->phone, 'sharing_off', $network->id, $member['userId'])) {
                        $this->messenger->send($link->phone, 'sharing_off', $locale, ['name' => $member['firstName']], $network->id, $member['userId']);
                        $sent++;
                    }

                    continue;
                }
                $message = $this->composer->forMember($state, $member['userId'], $locale);
                $this->messenger->send($link->phone, $message['template'], $locale, $message['params'], $network->id, $member['userId']);
                $sent++;
            }
        }

        return $sent;
    }

    /** 07:00 to 23:00 Tunis, both included. */
    public static function inHours(CarbonImmutable $now): bool
    {
        $t = $now->setTimezone('Africa/Tunis');

        return $t->hour >= 7 && ($t->hour < 23 || ($t->hour === 23 && $t->minute === 0));
    }
}
