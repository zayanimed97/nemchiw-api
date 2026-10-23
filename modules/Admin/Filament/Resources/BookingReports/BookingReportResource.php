<?php

namespace Modules\Admin\Filament\Resources\BookingReports;

use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Admin\Models\AdminAction;
use Modules\Bookings\Actions\ResolveReport;
use Modules\Bookings\Models\BookingReport;

final class BookingReportResource extends Resource
{
    protected static ?string $model = BookingReport::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-flag';

    protected static ?string $navigationLabel = 'Booking reports';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = BookingReport::query()->where('status', 'open')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        $resolve = fn (string $name, string $label, string $outcome, string $color) => Action::make($name)
            ->label($label)->color($color)->requiresConfirmation()
            ->visible(fn (BookingReport $record) => $record->status === 'open')
            ->action(function (BookingReport $record) use ($outcome) {
                app(ResolveReport::class)($record, $outcome, (string) auth('admin')->id());
                AdminAction::query()->create(['admin_id' => auth('admin')->id(), 'action' => substr($outcome, 0, 16),
                    'target_kind' => 'booking_report', 'target_id' => $record->id, 'changes' => null]);
            });

        return $table
            ->columns([
                TextColumn::make('reason')->badge(),
                TextColumn::make('note')->wrap(),
                TextColumn::make('booking.centre_id')->label('Centre'),
                TextColumn::make('booking.check_in')->label('Check-in')->date(),
                TextColumn::make('booking.status')->label('Booking')->badge(),
                TextColumn::make('reporter_id')->label('Reporter')->copyable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('created_at')->since()->sortable(),
            ])
            ->defaultSort('created_at')
            ->filters([SelectFilter::make('status')->options(array_combine(
                ['open', ...BookingReport::OUTCOMES], ['open', ...BookingReport::OUTCOMES],
            ))->default('open')])
            ->recordActions([
                $resolve('closeNoPenalty', 'Close, no penalty', 'closed_no_penalty', 'gray'),
                $resolve('closeCentre', 'Close as centre cancellation', 'closed_centre', 'danger'),
                $resolve('dismiss', 'Dismiss', 'dismissed', 'gray'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListBookingReports::route('/')];
    }
}
