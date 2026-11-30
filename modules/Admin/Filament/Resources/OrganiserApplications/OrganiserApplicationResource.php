<?php

namespace Modules\Admin\Filament\Resources\OrganiserApplications;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Admin\Models\AdminAction;
use Modules\Identity\Models\User;
use Modules\Organisers\Actions\DecideApplication;
use Modules\Organisers\Models\OrganiserApplication;
use Modules\Organisers\Models\OrganiserDocument;
use Modules\Organisers\Services\DuplicateFinder;

final class OrganiserApplicationResource extends Resource
{
    protected static ?string $model = OrganiserApplication::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationLabel = 'Organiser applications';

    public static function getNavigationBadge(): ?string
    {
        $count = OrganiserApplication::query()->where('status', 'submitted')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('user_id')->label('User')->copyable(),
                TextColumn::make('regions')->badge(),
                TextColumn::make('experience_years')->label('Years'),
                TextColumn::make('referred_by')->label('Sent by')->copyable()->placeholder('—'),
                TextColumn::make('status')->badge(),
                TextColumn::make('duplicates')->label('Duplicates')->badge()->color('warning')
                    ->state(fn (OrganiserApplication $record) => count(app(DuplicateFinder::class)->forApplication($record->id)) ?: null)
                    ->placeholder('None'),
                TextColumn::make('submitted_at')->since()->sortable(),
            ])
            // Every status shows (a decided application must stay findable): waiting ones first,
            // oldest first, then the rest, newest first.
            ->defaultSort(fn (Builder $query) => $query
                ->orderByRaw("case when status = 'submitted' then 0 else 1 end")
                ->orderByRaw("case when status = 'submitted' then submitted_at end asc")
                ->orderByDesc('submitted_at'))
            ->filters([SelectFilter::make('status')->options(array_combine(
                ['draft', 'submitted', 'approved', 'rejected', 'revoked'],
                ['draft', 'submitted', 'approved', 'rejected', 'revoked'],
            ))])
            ->recordActions([
                Action::make('documents')
                    ->modalHeading('Documents')
                    ->modalContent(fn (OrganiserApplication $record) => view('admin::organiser-documents', [
                        'documents' => $record->documents,
                        'duplicates' => array_map(fn (array $flag) => $flag + [
                            'otherName' => User::query()->whereKey($flag['otherUserId'])->value('first_name') ?? '',
                            'otherDocument' => $flag['otherFileExists'] ? OrganiserDocument::query()->where('application_id', $flag['otherApplicationId'])->where('type', $flag['otherType'])->first() : null,
                        ], app(DuplicateFinder::class)->forApplication($record->id)),
                    ]))
                    ->modalSubmitAction(false),
                Action::make('approveWithTrial')->label('Approve with trial (10 credits)')->color('success')->requiresConfirmation()
                    ->modalDescription('Check the duplicate flags first: the trial is once per person.')
                    ->visible(fn (OrganiserApplication $record) => $record->status === 'submitted' && ! app(DecideApplication::class)->trialGiven($record->user_id))
                    ->action(function (OrganiserApplication $record) {
                        app(DecideApplication::class)->approve($record, withTrial: true, adminId: (string) auth('admin')->id());
                        self::log('approved_trial', $record);
                    }),
                Action::make('approve')->label('Approve without trial')->color('success')->requiresConfirmation()
                    ->visible(fn (OrganiserApplication $record) => $record->status === 'submitted')
                    ->action(function (OrganiserApplication $record) {
                        app(DecideApplication::class)->approve($record, withTrial: false, adminId: (string) auth('admin')->id());
                        self::log('approved', $record);
                    }),
                Action::make('reject')->color('danger')
                    ->visible(fn (OrganiserApplication $record) => $record->status === 'submitted')
                    ->schema([Textarea::make('reason')->required()->maxLength(500)])
                    ->action(function (OrganiserApplication $record, array $data) {
                        app(DecideApplication::class)->reject($record, $data['reason']);
                        self::log('rejected', $record);
                    }),
                Action::make('revoke')->color('danger')
                    ->visible(fn (OrganiserApplication $record) => $record->status === 'approved')
                    ->schema([Textarea::make('reason')->required()->maxLength(500)])
                    ->action(function (OrganiserApplication $record, array $data) {
                        app(DecideApplication::class)->revoke($record, $data['reason']);
                        self::log('revoked', $record);
                    }),
            ]);
    }

    private static function log(string $action, OrganiserApplication $record): void
    {
        AdminAction::query()->create([
            'admin_id' => auth('admin')->id(), 'action' => $action,
            'target_kind' => 'org_application', 'target_id' => $record->id, 'changes' => null,
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListOrganiserApplications::route('/')];
    }
}
