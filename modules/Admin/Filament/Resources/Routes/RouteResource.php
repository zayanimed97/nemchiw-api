<?php

namespace Modules\Admin\Filament\Resources\Routes;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Admin\Models\AdminAction;
use Modules\Trips\Actions\PublishRoute;
use Modules\Trips\Models\SeriesHike;
use Modules\Trips\Models\TripRoute;

/** Community hosts' routes wait here before they go live; certified organisers' are live at once. */
final class RouteResource extends Resource
{
    protected static ?string $model = TripRoute::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $log = fn (TripRoute $record, string $action) => AdminAction::query()->create(['admin_id' => auth('admin')->id(),
            'action' => $action, 'target_kind' => 'route', 'target_id' => $record->id, 'changes' => null]);

        return $table
            ->columns([
                TextColumn::make('series_id')->label('Trip')->copyable(),
                TextColumn::make('series_hike_id')->label('Hike')->state(fn (TripRoute $record) => ($day = SeriesHike::query()->whereKey($record->series_hike_id)->value('day')) === null ? '—' : 'Day '.$day),
                TextColumn::make('organiser_id')->label('Host')->copyable(),
                TextColumn::make('length_m')->label('Length (m)'),
                TextColumn::make('climb_m')->label('Climb (m)'),
                TextColumn::make('meeting_points')->label('Meeting points')->formatStateUsing(fn ($state, TripRoute $record) => count($record->meeting_points)),
                TextColumn::make('recorded_at')->dateTime(),
                TextColumn::make('status')->badge(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([SelectFilter::make('status')->options(array_combine(
                ['pending', 'live', 'rejected', 'replaced'], ['pending', 'live', 'rejected', 'replaced'],
            ))->default('pending')])
            ->recordActions([
                Action::make('geojson')->label('Map')->url(fn (TripRoute $record) => 'https://geojson.io/#data=data:application/json,'
                    .rawurlencode(json_encode(['type' => 'LineString', 'coordinates' => array_map(fn ($p) => [$p[0], $p[1]], $record->points)])))
                    ->openUrlInNewTab(),
                Action::make('approve')->label('Approve')->color('success')
                    ->visible(fn (TripRoute $record) => $record->status === TripRoute::PENDING)
                    ->action(function (TripRoute $record) use ($log) {
                        PublishRoute::goLive($record, auth('admin')->id());
                        $log($record, 'route_approved');
                    }),
                Action::make('reject')->label('Reject')->color('danger')
                    ->visible(fn (TripRoute $record) => $record->status === TripRoute::PENDING)
                    ->schema([TextInput::make('reason')->maxLength(200)])
                    ->action(function (TripRoute $record, array $data) use ($log) {
                        $record->forceFill(['status' => TripRoute::REJECTED, 'reviewed_by' => auth('admin')->id(),
                            'reject_reason' => $data['reason'] ?? null])->save();
                        $log($record, 'route_rejected');
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListRoutes::route('/')];
    }
}
