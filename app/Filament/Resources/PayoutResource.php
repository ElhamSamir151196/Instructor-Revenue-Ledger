<?php

namespace App\Filament\Resources;

use App\Enums\PayoutStatus;
use App\Filament\Resources\PayoutResource\Pages;
use App\Models\Payout;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class PayoutResource extends Resource
{
    protected static ?string $model = Payout::class;
    protected static ?string $navigationIcon = 'heroicon-o-credit-card';
    protected static ?string $navigationLabel = 'Payouts';
    protected static ?string $navigationGroup = 'Revenue';

    // Read-only — no create / edit / delete
    public static function canCreate(): bool  { return false; }
    public static function canEdit($record): bool  { return false; }
    public static function canDelete($record): bool { return false; }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('instructor.name')
                    ->label('Instructor')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('period')
                    ->label('Period')
                    ->sortable(),

                Tables\Columns\TextColumn::make('amount_cents')
                    ->label('Amount')
                    ->formatStateUsing(fn (int $state): string => 'EGP ' . number_format($state / 100, 2))
                    ->sortable(),

                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (PayoutStatus $state): string => match ($state) {
                        PayoutStatus::Paid       => 'success',
                        PayoutStatus::Pending    => 'gray',
                        PayoutStatus::Processing => 'info',
                        PayoutStatus::Failed     => 'danger',
                        PayoutStatus::Unknown    => 'warning',
                    })
                    ->formatStateUsing(fn (PayoutStatus $state): string => ucfirst($state->value)),

                Tables\Columns\TextColumn::make('provider_ref')
                    ->label('Provider Ref')
                    ->placeholder('—')
                    ->copyable(),

                Tables\Columns\TextColumn::make('initiated_at')
                    ->label('Initiated')
                    ->dateTime()
                    ->since()
                    ->sortable(),

                Tables\Columns\TextColumn::make('confirmed_at')
                    ->label('Confirmed')
                    ->dateTime()
                    ->since()
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options(
                        collect(PayoutStatus::cases())
                            ->mapWithKeys(fn ($case) => [$case->value => ucfirst($case->value)])
                            ->toArray()
                    ),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayouts::route('/'),
        ];
    }
}
