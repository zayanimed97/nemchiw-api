<?php

namespace Modules\Admin\Filament\Resources\SafetyMessages;

use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Safety\Models\SafetyMessage;

/** WhatsApp safety messages in and out, read-only: what a family was told, and when. */
final class SafetyMessageResource extends Resource
{
    protected static ?string $model = SafetyMessage::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = 'Safety messages';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('direction')->badge(),
                TextColumn::make('phone')->searchable()->copyable(),
                TextColumn::make('template'),
                TextColumn::make('locale'),
                TextColumn::make('body')->wrap()->limit(300),
                TextColumn::make('network_id')->label('Network')->copyable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('direction')->options(['out' => 'out', 'in' => 'in']),
                SelectFilter::make('template')->options(fn () => SafetyMessage::query()->whereNotNull('template')->distinct()->pluck('template', 'template')->all()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSafetyMessages::route('/')];
    }
}
