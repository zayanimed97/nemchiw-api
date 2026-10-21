<?php

namespace Modules\Billing\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** The one settings row: the fee rate (basis points) and the account organisers pay into. */
final class Settings
{
    /** @return array{feeBps: int, rib: ?string, holderName: ?string} */
    public function get(): array
    {
        $row = DB::table('billing_settings')->where('id', 1)->first();

        return [
            'feeBps' => (int) ($row->fee_bps ?? 1000),
            'rib' => $row->rib ?? null,
            'holderName' => $row->holder_name ?? null,
        ];
    }

    /**
     * @param  array{feeBps: int, rib: ?string, holderName: ?string}  $values
     * @return array{before: array{feeBps: int, rib: ?string, holderName: ?string}, after: array{feeBps: int, rib: ?string, holderName: ?string}}
     */
    public function save(array $values, string $adminId): array
    {
        Validator::make($values, [
            'feeBps' => ['required', 'integer', 'min:0', 'max:10000'],
            'rib' => ['nullable', 'string', 'regex:/^\d{20}$/'],
            'holderName' => ['nullable', 'string', 'max:120'],
        ])->validate();

        $before = $this->get();
        DB::table('billing_settings')->updateOrInsert(['id' => 1], [
            'fee_bps' => $values['feeBps'],
            'rib' => $values['rib'],
            'holder_name' => $values['holderName'],
            'updated_at' => now(),
        ]);

        return ['before' => $before, 'after' => $this->get()];
    }
}
