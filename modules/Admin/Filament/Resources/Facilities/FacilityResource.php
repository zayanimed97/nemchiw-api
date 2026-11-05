<?php

namespace Modules\Admin\Filament\Resources\Facilities;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Admin\Places\PlaceModels;
use Modules\Care\Models\Facility;
use Modules\Shared\Support\Governorates;

/** Hospitals, health centres and civil protection for nearest care. The team checks each one near a place. */
final class FacilityResource extends Resource
{
    protected static ?string $model = Facility::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-plus-circle';

    /** "Near a place" = within this of any spot, trail or centre. */
    private const NEAR_KM = 50;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name_ar')->label('Name (Arabic)'),
            TextInput::make('name_fr')->label('Name (French)'),
            TextInput::make('name_en')->label('Name (English)'),
            Select::make('kind')->required()->options(array_combine(Facility::KINDS, Facility::KINDS)),
            TextInput::make('latitude')->numeric()->required()->minValue(30)->maxValue(38),
            TextInput::make('longitude')->numeric()->required()->minValue(7)->maxValue(12),
            TextInput::make('phone')->tel(),
            Select::make('governorate')->options(array_combine(Governorates::ALL, Governorates::ALL)),
            Select::make('source')->required()->default('team')->options(array_combine(Facility::SOURCES, Facility::SOURCES)),
            Select::make('status')->required()->default('live')->options(['live' => 'live', 'hidden' => 'hidden']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name_fr')->label('Name')->searchable(['name_fr', 'name_ar', 'name_en'])
                    ->formatStateUsing(fn ($state, Facility $record) => $record->name_fr ?? $record->name_ar ?? $record->name_en),
                TextColumn::make('kind')->badge(),
                TextColumn::make('governorate')->sortable(),
                TextColumn::make('phone'),
                TextColumn::make('latitude')->label('Map')
                    ->formatStateUsing(fn ($state, Facility $record) => sprintf('%.4f, %.4f', $record->latitude, $record->longitude))
                    ->url(fn (Facility $record) => sprintf('https://www.openstreetmap.org/?mlat=%F&mlon=%F#map=16/%F/%F', $record->latitude, $record->longitude, $record->latitude, $record->longitude), true),
                TextColumn::make('checked_at')->label('Checked')->since()->placeholder('Not checked'),
                TextColumn::make('source'),
            ])
            ->defaultSort('updated_at', 'desc')
            ->filters([
                Filter::make('unchecked')->label('Not checked')->query(fn (Builder $q) => $q->whereNull('checked_at')),
                Filter::make('nearPlace')->label('Near a place (50 km)')->query(fn (Builder $q) => $q->whereIn('id', self::nearPlaceIds())),
                SelectFilter::make('kind')->options(array_combine(Facility::KINDS, Facility::KINDS)),
                SelectFilter::make('governorate')->options(array_combine(Governorates::ALL, Governorates::ALL)),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('markChecked')->label('Mark checked')->requiresConfirmation()
                    ->visible(fn (Facility $record) => $record->checked_at === null)
                    ->action(fn (Facility $record) => $record->forceFill(['checked_at' => now(), 'checked_by' => auth('admin')->id()])->save()),
                EditAction::make(), DeleteAction::make(), RestoreAction::make(),
            ]);
    }

    /** @return list<string> */
    private static function nearPlaceIds(): array
    {
        $places = collect(PlaceModels::ALL)->flatMap(fn (string $model) => $model::query()->get(['latitude', 'longitude']))
            ->map(fn ($p) => [(float) $p->latitude, (float) $p->longitude]);

        return Facility::query()->get(['id', 'latitude', 'longitude'])
            ->filter(fn (Facility $f) => $places->contains(fn ($p) => self::km($p[0], $p[1], $f->latitude, $f->longitude) <= self::NEAR_KM))
            ->pluck('id')->values()->all();
    }

    private static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * asin(min(1, sqrt($a)));
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFacilities::route('/'),
            'create' => Pages\CreateFacility::route('/create'),
            'edit' => Pages\EditFacility::route('/{record}/edit'),
        ];
    }
}
