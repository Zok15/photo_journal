<?php

namespace App\Filament\Resources\Series\Tables;

use App\Models\Series;
use App\Services\Series\SeriesModeration;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SeriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->sortable(),
                TextColumn::make('title')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('user.name')
                    ->label('Author')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('photos_count')
                    ->counts('photos')
                    ->label('Photos')
                    ->sortable(),
                IconColumn::make('is_public')
                    ->label('Public')
                    ->boolean(),
                TextColumn::make('publication_status')
                    ->label('Publication')
                    ->badge()
                    ->sortable(),
                TextColumn::make('moderation_status')
                    ->label('Moderation')
                    ->badge()
                    ->sortable(),
                TextColumn::make('moderation_reason')
                    ->limit(80)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('moderation_labels')
                    ->badge()
                    ->separator(',')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('publication_requested_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('moderated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('moderator.name')
                    ->label('Moderated by')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('publication_status')
                    ->options([
                        Series::PUBLICATION_DRAFT => 'draft',
                        Series::PUBLICATION_PENDING_MODERATION => 'pending_moderation',
                        Series::PUBLICATION_PUBLISHED => 'published',
                        Series::PUBLICATION_REJECTED => 'rejected',
                    ]),
            ])
            ->recordActions([
                Action::make('publishWithoutChecks')
                    ->label('Publish without checks')
                    ->requiresConfirmation()
                    ->visible(fn (Series $record): bool => in_array((string) $record->publication_status, [
                        Series::PUBLICATION_PENDING_MODERATION,
                        Series::PUBLICATION_REJECTED,
                    ], true))
                    ->action(function (Series $record): void {
                        app(SeriesModeration::class)->decideSeries($record, auth()->id(), true);
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
