<?php

namespace Modules\Admin\Filament\Resources\BillingInvoices;

use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Admin\Models\AdminAction;
use Modules\Billing\Actions\MarkPaid;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Support\Money;
use Modules\Identity\Models\User;

/** Every organiser's monthly invoices. Mark paid settles one without a receipt (money that came another way). */
final class BillingInvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Invoices';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('organiser')->state(fn (Invoice $i) => User::query()->whereKey($i->organiser_id)->value('first_name') ?? $i->organiser_id),
                TextColumn::make('organiser_id')->label('Organiser id')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('month')->sortable(),
                TextColumn::make('campers'),
                TextColumn::make('total')->state(fn (Invoice $i) => Money::format($i->total_millimes).' TND'),
                TextColumn::make('status')->badge(),
                TextColumn::make('due_at')->label('Due')->dateTime(),
                TextColumn::make('paid_by'),
                TextColumn::make('reference')->searchable()->copyable(),
            ])
            ->defaultSort('month', 'desc')
            ->filters([SelectFilter::make('status')->options(['open' => 'Open', 'paid' => 'Paid'])])
            ->recordActions([
                Action::make('markPaid')->label('Mark paid')->requiresConfirmation()
                    ->visible(fn (Invoice $i) => $i->status === Invoice::OPEN)
                    ->action(function (Invoice $i) {
                        app(MarkPaid::class)($i->id, (string) auth('admin')->id());
                        AdminAction::query()->create([
                            'admin_id' => auth('admin')->id(), 'action' => 'invoice.mark_paid', 'target_kind' => 'invoice', 'target_id' => $i->id, 'changes' => null,
                        ]);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListBillingInvoices::route('/')];
    }
}
