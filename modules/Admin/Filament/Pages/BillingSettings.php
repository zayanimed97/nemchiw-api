<?php

namespace Modules\Admin\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\AdminAction;
use Modules\Billing\Services\Settings;
use Modules\Billing\Support\Money;

/** The account organisers and centres pay into. Changes show in the app at once. */
final class BillingSettings extends Page
{
    protected string $view = 'admin::billing-settings';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $title = 'Payments settings';

    /** @return array{rib: ?string, holderName: ?string} */
    public function getCurrent(): array
    {
        $s = app(Settings::class)->get();

        return ['rib' => $s['rib'], 'holderName' => $s['holderName']];
    }

    /** @return list<array{at: string, changes: ?array}> */
    public function getChanges(): array
    {
        return AdminAction::query()->where('action', 'billing_settings.save')->latest('created_at')->limit(20)->get()
            ->map(fn (AdminAction $a) => ['at' => (string) $a->created_at, 'changes' => $a->changes])->values()->all();
    }

    public function editAction(): Action
    {
        return Action::make('edit')
            ->label('Edit')
            ->fillForm(fn () => $this->getCurrent())
            ->schema([
                TextInput::make('rib')->label('RIB')->regex('/^\d{20}$/')->validationMessages(['regex' => 'A RIB is 20 digits.'])
                    ->helperText('20 digits. Shown on Pay now with a copy button.'),
                TextInput::make('holderName')->label("Account holder's full name")->maxLength(120),
            ])
            ->action(function (array $data) {
                $result = app(Settings::class)->save([
                    'rib' => ($data['rib'] ?? '') === '' ? null : $data['rib'],
                    'holderName' => ($data['holderName'] ?? '') === '' ? null : $data['holderName'],
                ], (string) auth('admin')->id());
                AdminAction::query()->create([
                    'admin_id' => auth('admin')->id(), 'action' => 'billing_settings.save', 'target_kind' => 'billing_settings',
                    'target_id' => '1', 'changes' => $result,
                ]);
            });
    }

    public function getReferralCredits(): int
    {
        return app(Settings::class)->referralCredits();
    }

    public function referralAction(): Action
    {
        return Action::make('referral')
            ->label('Edit referral reward')
            ->fillForm(fn () => ['credits' => $this->getReferralCredits()])
            ->schema([
                TextInput::make('credits')->label('Credits to the organiser who sent a new one')->required()->integer()->minValue(0)->maxValue(50)
                    ->helperText("Given when the new organiser's first pack is accepted. 0 turns referrals off; the app then hides the code."),
            ])
            ->action(function (array $data) {
                $result = app(Settings::class)->saveReferralCredits((int) $data['credits']);
                AdminAction::query()->create([
                    'admin_id' => auth('admin')->id(), 'action' => 'referral_credits.save', 'target_kind' => 'billing_settings',
                    'target_id' => '1', 'changes' => $result,
                ]);
            });
    }

    /** @return array<int, string> months => price in TND */
    public function getSubscriptionPrices(): array
    {
        return DB::table('subscription_options')->orderBy('months')->pluck('price_millimes', 'months')
            ->map(fn ($m) => Money::format((int) $m))->all();
    }

    public function subscriptionPricesAction(): Action
    {
        return Action::make('subscriptionPrices')
            ->label('Edit centre subscription prices')
            ->fillForm(fn () => ['m1' => $this->getSubscriptionPrices()[1] ?? null, 'm3' => $this->getSubscriptionPrices()[3] ?? null, 'm12' => $this->getSubscriptionPrices()[12] ?? null])
            ->schema([
                TextInput::make('m1')->label('1 month (TND)')->required()->numeric()->minValue(0),
                TextInput::make('m3')->label('3 months (TND)')->required()->numeric()->minValue(0),
                TextInput::make('m12')->label('12 months (TND)')->required()->numeric()->minValue(0),
            ])
            ->action(function (array $data) {
                $before = $this->getSubscriptionPrices();
                foreach ([1 => 'm1', 3 => 'm3', 12 => 'm12'] as $months => $key) {
                    DB::table('subscription_options')->updateOrInsert(['months' => $months], ['price_millimes' => (int) round(((float) $data[$key]) * 1000)]);
                }
                AdminAction::query()->create([
                    'admin_id' => auth('admin')->id(), 'action' => 'subscription_prices.save', 'target_kind' => 'billing_settings',
                    'target_id' => '1', 'changes' => ['before' => $before, 'after' => $this->getSubscriptionPrices()],
                ]);
            });
    }
}
