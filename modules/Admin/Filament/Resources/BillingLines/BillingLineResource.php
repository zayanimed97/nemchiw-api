<?php

namespace Modules\Admin\Filament\Resources\BillingLines;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Admin\Models\AdminAction;
use Modules\Billing\Actions\VoidLine;
use Modules\Billing\Models\BillingLine;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Support\Money;
use Modules\Identity\Models\User;
use Modules\Trips\Models\Trip;

/** One line per scanned camper. Void one (a wrong scan, an upheld dispute) unless its invoice is paid. */
final class BillingLineResource extends Resource
{
    protected static ?string $model = BillingLine::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $navigationLabel = 'Billing lines';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('organiser')->state(fn (BillingLine $l) => User::query()->whereKey($l->organiser_id)->value('first_name') ?? ''),
                TextColumn::make('camper')->state(fn (BillingLine $l) => User::query()->whereKey($l->user_id)->value('first_name') ?? ''),
                TextColumn::make('trip')->state(fn (BillingLine $l) => Trip::query()->whereKey($l->trip_id)->value('title') ?? ''),
                TextColumn::make('month')->sortable(),
                TextColumn::make('fee')->state(fn (BillingLine $l) => Money::format($l->fee_millimes).' TND'),
                TextColumn::make('invoice_id')->label('Invoice')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('organiser_id')->label('Organiser id')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('voided_at')->label('Voided')->since(),
                TextColumn::make('void_reason')->wrap(),
            ])
            ->defaultSort('scanned_at', 'desc')
            ->recordActions([
                Action::make('void')->color('danger')
                    ->visible(fn (BillingLine $l) => $l->voided_at === null
                        && ($l->invoice_id === null || Invoice::query()->whereKey($l->invoice_id)->value('status') === Invoice::OPEN))
                    ->schema([Textarea::make('reason')->required()->maxLength(255)])
                    ->action(function (BillingLine $l, array $data) {
                        app(VoidLine::class)($l->id, $data['reason'], (string) auth('admin')->id());
                        AdminAction::query()->create([
                            'admin_id' => auth('admin')->id(), 'action' => 'billing_line.void', 'target_kind' => 'billing_line',
                            'target_id' => (string) $l->id, 'changes' => ['reason' => $data['reason']],
                        ]);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListBillingLines::route('/')];
    }
}
