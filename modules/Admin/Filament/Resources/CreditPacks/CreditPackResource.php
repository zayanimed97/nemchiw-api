<?php

namespace Modules\Admin\Filament\Resources\CreditPacks;

use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Admin\Models\AdminAction;
use Modules\Billing\Models\CreditPack;
use Modules\Billing\Support\Money;

/** What organisers can buy. A price change applies to new purchases only. */
final class CreditPackResource extends Resource
{
    protected static ?string $model = CreditPack::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-ticket';

    protected static ?string $navigationLabel = 'Credit packs';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('credits')->required()->integer()->minValue(1)->maxValue(500),
            TextInput::make('price_tnd')->label('Price (TND)')->required()->numeric()->minValue(0)->maxValue(100000),
            TextInput::make('position')->integer()->default(0)->helperText('Smaller first'),
            Toggle::make('active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        $toMillimes = function (array $data): array {
            $data['price_millimes'] = (int) round(((float) $data['price_tnd']) * 1000);
            unset($data['price_tnd']);

            return $data;
        };
        $log = fn (string $action, CreditPack $pack) => AdminAction::query()->create([
            'admin_id' => auth('admin')->id(), 'action' => $action, 'target_kind' => 'credit_pack', 'target_id' => $pack->id,
            'changes' => ['credits' => $pack->credits, 'priceMillimes' => $pack->price_millimes, 'active' => $pack->active],
        ]);

        return $table
            ->columns([
                TextColumn::make('credits'),
                TextColumn::make('price_millimes')->label('Price')->formatStateUsing(fn (int $state) => Money::format($state).' TND'),
                TextColumn::make('each')->label('Each')->state(fn (CreditPack $p) => Money::format(intdiv($p->price_millimes, max(1, $p->credits))).' TND'),
                TextColumn::make('position'),
                IconColumn::make('active')->boolean(),
            ])
            ->defaultSort('position')
            ->headerActions([
                CreateAction::make()->mutateDataUsing($toMillimes)->after(fn (CreditPack $record) => $log('credit_pack.create', $record)),
            ])
            ->recordActions([
                EditAction::make()
                    ->fillForm(fn (CreditPack $record) => ['credits' => $record->credits, 'price_tnd' => Money::format($record->price_millimes), 'position' => $record->position, 'active' => $record->active])
                    ->mutateDataUsing($toMillimes)
                    ->after(fn (CreditPack $record) => $log('credit_pack.edit', $record)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListCreditPacks::route('/')];
    }
}
