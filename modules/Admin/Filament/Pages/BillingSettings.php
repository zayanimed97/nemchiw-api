<?php

namespace Modules\Admin\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Modules\Admin\Models\AdminAction;
use Modules\Billing\Services\Settings;

/** The account organisers and centres pay into. Changes show in the app at once. */
final class BillingSettings extends Page
{
    protected string $view = 'admin::billing-settings';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $title = 'Billing';

    /** @return array{rib: ?string, holderName: ?string} */
    public function getCurrent(): array
    {
        $s = app(Settings::class)->get();

        return ['rib' => $s['rib'], 'holderName' => $s['holderName']];
    }

    /** @return list<array{at: string, changes: ?array}> */
    public function getChanges(): array
    {
        return AdminAction::query()->where('target_kind', 'billing_settings')->latest('created_at')->limit(20)->get()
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
}
