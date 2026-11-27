<?php

namespace Modules\Billing\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** The one settings row: the account organisers and centres pay into, and the referral reward. */
final class Settings
{
    /** @return array{rib: ?string, holderName: ?string} */
    public function get(): array
    {
        $row = DB::table('billing_settings')->where('id', 1)->first();

        return [
            'rib' => $row->rib ?? null,
            'holderName' => $row->holder_name ?? null,
        ];
    }

    /** Credits to the organiser who sent a new one, on that one's first pack. 0 = referrals off. */
    public function referralCredits(): int
    {
        $value = DB::table('billing_settings')->where('id', 1)->value('referral_credits');

        return $value === null ? (int) config('billing.referral_credits') : (int) $value;
    }

    /** @return array{before: int, after: int} */
    public function saveReferralCredits(int $credits): array
    {
        Validator::make(['credits' => $credits], ['credits' => ['integer', 'between:0,50']])->validate();
        $before = $this->referralCredits();
        DB::table('billing_settings')->updateOrInsert(['id' => 1], ['referral_credits' => $credits, 'updated_at' => now()]);

        return ['before' => $before, 'after' => $this->referralCredits()];
    }

    /**
     * @param  array{rib: ?string, holderName: ?string}  $values
     * @return array{before: array{rib: ?string, holderName: ?string}, after: array{rib: ?string, holderName: ?string}}
     */
    public function save(array $values, string $adminId): array
    {
        Validator::make($values, [
            'rib' => ['nullable', 'string', 'regex:/^\d{20}$/'],
            'holderName' => ['nullable', 'string', 'max:120'],
        ])->validate();

        $before = $this->get();
        DB::table('billing_settings')->updateOrInsert(['id' => 1], [
            'rib' => $values['rib'],
            'holder_name' => $values['holderName'],
            'updated_at' => now(),
        ]);

        return ['before' => $before, 'after' => $this->get()];
    }
}
