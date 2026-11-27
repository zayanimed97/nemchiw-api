<?php

namespace Modules\Admin\Filament\Resources\Reports;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Admin\Models\AdminAction;
use Modules\Admin\Reports\ReportContext;
use Modules\Reports\Actions\ResolveReport;
use Modules\Reports\Models\Report;

/** Reports on people, trips, reviews, photos and places (request disputes stay in Trip reports). */
final class ReportResource extends Resource
{
    protected static ?string $model = Report::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static ?string $navigationLabel = 'Reports';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Report::query()->where('status', Report::OPEN)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        $fits = fn (string $outcome) => fn (Report $record) => $record->status === Report::OPEN
            && in_array($outcome, config("reports.outcomes.{$record->target_type}", []), true);
        $close = function (Report $record, string $outcome, ?string $message = null, ?string $banReason = null): void {
            app(ResolveReport::class)($record, $outcome, (string) auth('admin')->id(), $message, $banReason);
            AdminAction::query()->create(['admin_id' => auth('admin')->id(), 'action' => "report.{$outcome}",
                'target_kind' => 'report', 'target_id' => $record->id, 'changes' => array_filter(['message' => $message, 'ban_reason' => $banReason])]);
        };

        return $table
            ->columns([
                TextColumn::make('target_type')->label('What')->badge(),
                TextColumn::make('target_id')->label('Target')->copyable()->limit(30),
                TextColumn::make('reason')->badge(),
                TextColumn::make('note')->wrap(),
                TextColumn::make('reporter_id')->label('Reporter')->copyable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('outcome')->badge(),
                TextColumn::make('created_at')->since()->sortable(),
            ])
            ->defaultSort('created_at')
            ->filters([
                SelectFilter::make('status')->options(['open' => 'open', 'closed' => 'closed'])->default('open'),
                SelectFilter::make('target_type')->label('What')->options(array_combine(array_keys(config('reports.reasons')), array_keys(config('reports.reasons')))),
            ])
            ->recordActions([
                Action::make('context')->label('Context')->color('gray')
                    ->modalContent(fn (Report $record) => view('admin::report-context', ['report' => $record, 'context' => app(ReportContext::class)->for($record)]))
                    ->modalSubmitAction(false),
                Action::make('dismiss')->color('gray')->requiresConfirmation()->visible($fits('dismissed'))
                    ->action(fn (Report $record) => $close($record, 'dismissed')),
                Action::make('resolve')->label('Resolved')->color('success')->requiresConfirmation()->visible($fits('resolved'))
                    ->action(fn (Report $record) => $close($record, 'resolved')),
                Action::make('warn')->color('warning')->visible($fits('warned'))
                    ->schema([Textarea::make('message')->label('Warning (the person sees it on their Profile)')->required()->maxLength(1000)])
                    ->action(fn (Report $record, array $data) => $close($record, 'warned', $data['message'])),
                Action::make('remove')->color('danger')->requiresConfirmation()->visible($fits('removed'))
                    ->label(fn (Report $record) => $record->target_type === 'user' ? 'Remove profile photo' : 'Remove')
                    ->action(fn (Report $record) => $close($record, 'removed')),
                Action::make('ban')->color('danger')->visible($fits('banned'))
                    ->schema([Textarea::make('banReason')->label('Ban reason')->required()->maxLength(500)])
                    ->action(fn (Report $record, array $data) => $close($record, 'banned', banReason: $data['banReason'])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListReports::route('/')];
    }
}
