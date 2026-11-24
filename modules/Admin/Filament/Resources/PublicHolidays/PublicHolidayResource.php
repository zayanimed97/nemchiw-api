<?php

namespace Modules\Admin\Filament\Resources\PublicHolidays;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Billing\Models\PublicHoliday;

/** Days that cost 2 credits like a weekend. Islamic holidays move: enter each year's dates. */
final class PublicHolidayResource extends Resource
{
    protected static ?string $model = PublicHoliday::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationLabel = 'Public holidays';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('date')->required()->unique(PublicHoliday::class, 'date'),
            TextInput::make('name')->required()->maxLength(80),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([TextColumn::make('date')->date()->sortable(), TextColumn::make('name')])
            ->defaultSort('date')
            ->headerActions([CreateAction::make()])
            ->recordActions([DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPublicHolidays::route('/')];
    }
}
