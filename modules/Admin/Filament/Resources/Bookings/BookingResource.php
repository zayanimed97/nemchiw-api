<?php

namespace Modules\Admin\Filament\Resources\Bookings;

use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Support\BookingStatus;

/** Centre bookings, read-only: what happened, for answering reports and questions. */
final class BookingResource extends Resource
{
    protected static ?string $model = Booking::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $statuses = [BookingStatus::PENDING, BookingStatus::ACCEPTED, BookingStatus::JOINED, BookingStatus::DECLINED,
            BookingStatus::WITHDRAWN, BookingStatus::CANCELLED, BookingStatus::CLOSED, BookingStatus::LAPSED];

        return $table
            ->columns([
                TextColumn::make('centre_id')->label('Centre')->searchable(),
                TextColumn::make('check_in')->date()->sortable(),
                TextColumn::make('nights'),
                TextColumn::make('people'),
                TextColumn::make('total_tnd')->label('Total (TND)'),
                TextColumn::make('status')->badge(),
                TextColumn::make('ended_by'),
                TextColumn::make('leader_id')->label('Booker')->copyable(),
                TextColumn::make('created_at')->since()->sortable(),
            ])
            ->defaultSort('check_in', 'desc')
            ->filters([
                SelectFilter::make('status')->options(array_combine($statuses, $statuses)),
                SelectFilter::make('centre_id')->label('Centre')->options(fn () => Booking::query()->distinct()->pluck('centre_id', 'centre_id')->all()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListBookings::route('/')];
    }
}
