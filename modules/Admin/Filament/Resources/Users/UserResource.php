<?php

namespace Modules\Admin\Filament\Resources\Users;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Admin\Models\AdminAction;
use Modules\Billing\Models\CreditEntry;
use Modules\Billing\Services\CreditLedger;
use Modules\Identity\Contracts\Accounts;
use Modules\Identity\Models\User;
use Modules\Organisers\Models\OrganiserApplication;
use Modules\Reports\Models\Report;
use Modules\Reviews\Contracts\LeaderFlags;
use Modules\Shared\Errors\ApiException;

/** People: find someone, see their reports, ban or unban. Private details stay out of this list. */
final class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'People';

    public static function canCreate(): bool
    {
        return false;
    }

    /** Approved applications: the people certified as organisers, with the name they organise under. */
    private static function organiserApplications(): Builder
    {
        return OrganiserApplication::query()->where('status', 'approved');
    }

    public static function table(Table $table): Table
    {
        $log = fn (string $action, User $user, ?array $changes = null) => AdminAction::query()->create([
            'admin_id' => auth('admin')->id(), 'action' => $action, 'target_kind' => 'user', 'target_id' => $user->id, 'changes' => $changes,
        ]);

        return $table
            ->columns([
                TextColumn::make('first_name')->label('First name')->searchable(),
                TextColumn::make('id')->copyable()->searchable(),
                TextColumn::make('organiser_name')->label('Organiser')->badge()->placeholder('—')
                    ->state(fn (User $user) => self::organiserApplications()->where('user_id', $user->id)->value('name'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->orWhereIn('id',
                        self::organiserApplications()->where('name', 'like', '%'.$search.'%')->select('user_id'))),
                TextColumn::make('reports_received')->label('Reported')
                    ->state(fn (User $user) => Report::query()->where('target_type', 'user')->where('target_id', $user->id)->count()),
                TextColumn::make('reports_filed')->label('Reports filed')
                    ->state(fn (User $user) => Report::query()->where('reporter_id', $user->id)->count()),
                TextColumn::make('credits')->label('Credits')->state(fn (User $user) => app(CreditLedger::class)->balance($user->id) ?: null)->placeholder('0'),
                TextColumn::make('not_leading')->label('Not leading')->badge()->color('danger')
                    ->state(fn (User $user) => in_array($user->id, app(LeaderFlags::class)->flaggedOrganiserIds(), true)
                        ? count(app(LeaderFlags::class)->tripsFlagged($user->id)).' trips' : null),
                TextColumn::make('banned_at')->label('Banned')->since(),
                TextColumn::make('ban_reason')->wrap(),
                TextColumn::make('created_at')->since()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('banned')->queries(
                    true: fn (Builder $q) => $q->whereNotNull('banned_at'),
                    false: fn (Builder $q) => $q->whereNull('banned_at'),
                ),
                TernaryFilter::make('organisers')->label('Certified organisers')->queries(
                    true: fn (Builder $q) => $q->whereIn('id', self::organiserApplications()->select('user_id')),
                    false: fn (Builder $q) => $q->whereNotIn('id', self::organiserApplications()->select('user_id')),
                ),
            ])
            ->recordActions([
                Action::make('ban')->color('danger')->visible(fn (User $user) => $user->banned_at === null)
                    ->schema([Textarea::make('reason')->required()->maxLength(500)])
                    ->action(function (User $user, array $data) use ($log) {
                        app(Accounts::class)->ban($user->id, $data['reason'], (string) auth('admin')->id());
                        $log('user.ban', $user, ['reason' => $data['reason']]);
                    }),
                Action::make('creditsHistory')->label('Credits history')->color('gray')
                    ->modalHeading('Credits')
                    ->modalContent(fn (User $user) => view('admin::credits-history', [
                        'balance' => app(CreditLedger::class)->balance($user->id),
                        'entries' => CreditEntry::query()->where('organiser_id', $user->id)
                            ->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get(),
                    ]))
                    ->modalSubmitAction(false),
                Action::make('grantCredits')->label('Grant credits')->color('success')
                    ->schema([
                        TextInput::make('credits')->required()->integer()->minValue(1)->maxValue(500),
                        Textarea::make('note')->label('Note (the organiser reads it)')->required()->maxLength(300),
                    ])
                    ->action(function (User $user, array $data) use ($log) {
                        app(CreditLedger::class)->grant($user->id, (int) $data['credits'], 'grant', null, $data['note'], (string) auth('admin')->id(), null);
                        $log('credits.grant', $user, ['credits' => (int) $data['credits'], 'note' => $data['note']]);
                    }),
                Action::make('adjustCredits')->label('Adjust credits')->color('gray')
                    ->schema([
                        TextInput::make('delta')->label('Change (+ or -)')->required()->integer()->notIn([0])->minValue(-500)->maxValue(500),
                        Textarea::make('note')->required()->maxLength(300),
                    ])
                    ->action(function (User $user, array $data) use ($log) {
                        try {
                            app(CreditLedger::class)->adjust($user->id, (int) $data['delta'], $data['note'], (string) auth('admin')->id());
                            $log('credits.adjust', $user, ['delta' => (int) $data['delta'], 'note' => $data['note']]);
                        } catch (ApiException) {
                            Notification::make()->danger()->title('Not enough credits to take away')->send();
                        }
                    }),
                Action::make('unban')->color('gray')->requiresConfirmation()->visible(fn (User $user) => $user->banned_at !== null)
                    ->action(function (User $user) use ($log) {
                        app(Accounts::class)->unban($user->id, (string) auth('admin')->id());
                        $log('user.unban', $user);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListUsers::route('/')];
    }
}
