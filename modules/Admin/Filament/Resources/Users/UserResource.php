<?php

namespace Modules\Admin\Filament\Resources\Users;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Admin\Models\AdminAction;
use Modules\Identity\Contracts\Accounts;
use Modules\Identity\Models\User;
use Modules\Reports\Models\Report;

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

    public static function table(Table $table): Table
    {
        $log = fn (string $action, User $user, ?array $changes = null) => AdminAction::query()->create([
            'admin_id' => auth('admin')->id(), 'action' => $action, 'target_kind' => 'user', 'target_id' => $user->id, 'changes' => $changes,
        ]);

        return $table
            ->columns([
                TextColumn::make('first_name')->label('First name')->searchable(),
                TextColumn::make('id')->copyable()->searchable(),
                TextColumn::make('reports_received')->label('Reported')
                    ->state(fn (User $user) => Report::query()->where('target_type', 'user')->where('target_id', $user->id)->count()),
                TextColumn::make('reports_filed')->label('Reports filed')
                    ->state(fn (User $user) => Report::query()->where('reporter_id', $user->id)->count()),
                TextColumn::make('banned_at')->label('Banned')->since(),
                TextColumn::make('ban_reason')->wrap(),
                TextColumn::make('created_at')->since()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([TernaryFilter::make('banned')->queries(
                true: fn (Builder $q) => $q->whereNotNull('banned_at'),
                false: fn (Builder $q) => $q->whereNull('banned_at'),
            )])
            ->recordActions([
                Action::make('ban')->color('danger')->visible(fn (User $user) => $user->banned_at === null)
                    ->schema([Textarea::make('reason')->required()->maxLength(500)])
                    ->action(function (User $user, array $data) use ($log) {
                        app(Accounts::class)->ban($user->id, $data['reason'], (string) auth('admin')->id());
                        $log('user.ban', $user, ['reason' => $data['reason']]);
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
