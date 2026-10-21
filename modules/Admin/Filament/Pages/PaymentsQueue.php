<?php

namespace Modules\Admin\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Modules\Admin\Models\AdminAction;
use Modules\Billing\Actions\DecidePayment;
use Modules\Billing\Models\Payment;
use Modules\Billing\Support\Money;
use Modules\Identity\Models\User;

/** Organisers' receipts waiting for a decision, oldest first. Compare the amount shown with the photo. */
final class PaymentsQueue extends Page
{
    protected string $view = 'admin::payments-queue';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-library';

    protected static ?string $title = 'Payments';

    public static function getNavigationBadge(): ?string
    {
        $count = Payment::query()->where('status', Payment::PENDING)->count();

        return $count > 0 ? (string) $count : null;
    }

    /** @return list<array{id: string, organiser: string, invoices: list<string>, references: list<string>, amount: string, sentAt: ?string, receiptUrl: string}> */
    public function getPending(): array
    {
        return Payment::query()->where('status', Payment::PENDING)->orderBy('created_at')->orderBy('id')->with('invoices')->get()
            ->map(fn (Payment $p) => [
                'id' => $p->id,
                'organiser' => User::query()->whereKey($p->organiser_id)->value('first_name') ?? '',
                'invoices' => $p->invoices->sortBy('month')->pluck('month')->values()->all(),
                'references' => $p->invoices->sortBy('month')->pluck('reference')->values()->all(),
                'amount' => Money::format($p->amount_millimes).' TND',
                'sentAt' => $p->created_at?->toIso8601String(),
                'receiptUrl' => route('admin.receipt', ['payment' => $p->id]),
            ])->values()->all();
    }

    public function acceptAction(): Action
    {
        return Action::make('accept')
            ->color('success')
            ->requiresConfirmation()
            ->action(function (array $arguments) {
                app(DecidePayment::class)->accept($arguments['payment'], (string) auth('admin')->id());
                $this->log('payment.accept', $arguments['payment'], null);
            });
    }

    public function rejectAction(): Action
    {
        return Action::make('reject')
            ->color('danger')
            ->schema([Textarea::make('reason')->label('Reason (the organiser reads it word for word)')->required()->maxLength(500)])
            ->action(function (array $data, array $arguments) {
                app(DecidePayment::class)->reject($arguments['payment'], $data['reason'], (string) auth('admin')->id());
                $this->log('payment.reject', $arguments['payment'], ['reason' => $data['reason']]);
            });
    }

    private function log(string $action, string $paymentId, ?array $changes): void
    {
        AdminAction::query()->create([
            'admin_id' => auth('admin')->id(), 'action' => $action, 'target_kind' => 'payment', 'target_id' => $paymentId, 'changes' => $changes,
        ]);
    }
}
