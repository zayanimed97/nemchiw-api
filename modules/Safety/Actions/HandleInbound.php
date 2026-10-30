<?php

namespace Modules\Safety\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Modules\Identity\Contracts\People;
use Modules\Safety\Contracts\SafetyMessenger;
use Modules\Safety\Models\SafetyLink;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyRecipient;

/**
 * What a contact wrote or tapped on WhatsApp: yes or no to updates, an update now, pause until
 * morning, stop, or a language. Anything else gets the help line.
 */
final class HandleInbound
{
    /** Button payloads (as set on the Meta templates) and the words people type, lowercased. */
    private const WORDS = [
        'yes' => ['yes', 'oui', 'نعم', 'إيه', 'ايه', 'اي'],
        'no' => ['no', 'non', 'لا'],
        'update' => ['update', 'update_now', 'update now', 'nouvelles maintenant', 'آخر خبر توّا', 'mise à jour', 'mise a jour', 'جديد', 'آخر خبر', 'اخر خبر'],
        'pause' => ['pause', 'pause until morning', 'pause jusqu’au matin', "pause jusqu'au matin", 'وقّف', 'وقف', 'وقّف حتى الصباح'],
        'stop' => ['stop', 'arrêter', 'arreter', 'بطّل', 'بطل'],
        'fr' => ['français', 'francais', 'french'],
        'en' => ['english', 'anglais'],
        'ar' => ['دارجة', 'darija', 'عربي', 'arabe'],
    ];

    public function __construct(
        private readonly SafetyMessenger $messenger,
        private readonly People $people,
        private readonly AnswerAsks $asks,
    ) {}

    public function __invoke(string $phone, string $text): void
    {
        SafetyMessage::record($phone, 'in', $text);
        $recipient = SafetyRecipient::query()->firstOrCreate(['phone' => $phone], ['state' => 'pending']);
        $recipient->forceFill(['last_inbound_at' => now()])->save();

        $word = $this->word($text);
        match ($word) {
            'yes' => $this->set($recipient, ['state' => 'confirmed'], 'confirmed_reply'),
            'no' => $this->set($recipient, ['state' => 'declined'], 'declined_reply'),
            'pause' => $this->set($recipient, ['paused_until' => $this->nextMorning()], 'paused_reply'),
            'update' => $this->asks->ask($phone),
            'stop' => $this->set($recipient, ['state' => 'stopped'], 'stopped_reply'),
            'fr', 'en', 'ar' => $this->set($recipient, ['locale' => $word], 'language_reply'),
            default => $this->reply($phone, 'help_reply'),
        };
    }

    /** @param  array<string, mixed>  $changes */
    private function set(SafetyRecipient $recipient, array $changes, string $reply): void
    {
        $recipient->forceFill($changes)->save();
        $this->reply($recipient->phone, $reply);
    }

    private function reply(string $phone, string $key): void
    {
        $locale = SafetyRecipient::localeOf($phone);
        $this->messenger->send($phone, 'reply', $locale, ['text' => __("safety::safety.{$key}", ['names' => $this->campers($phone)], $locale)]);
    }

    /** First names of the campers this number is the contact of, for "during Amira's trips". */
    private function campers(string $phone): string
    {
        $ids = SafetyLink::query()->where('phone', $phone)->where('kind', 'emergency')->pluck('user_id')->all();

        return collect($this->people->publicProfiles($ids))->pluck('firstName')->filter()->join(', ');
    }

    private function word(string $text): ?string
    {
        // trim() works on bytes and would cut Arabic letters: strip punctuation with a UTF-8 regex.
        $t = (string) preg_replace('/^[\s*.!?؟،]+|[\s*.!?؟،]+$/u', '', Str::lower($text));
        foreach (self::WORDS as $word => $variants) {
            if (in_array($t, $variants, true)) {
                return $word;
            }
        }

        return null;
    }

    private function nextMorning(): CarbonImmutable
    {
        $now = CarbonImmutable::now('Africa/Tunis');
        $seven = $now->setTime(7, 0);

        return ($now->lt($seven) ? $seven : $seven->addDay())->utc();
    }
}
