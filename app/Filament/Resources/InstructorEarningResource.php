<?php

namespace App\Filament\Resources;

use App\Enums\PayoutStatus;
use App\Filament\Resources\InstructorEarningResource\Pages;
use App\Jobs\ProcessInstructorPayoutJob;
use App\Models\InstructorEarning;
use App\Models\Payout;
use App\Models\PayoutItem;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InstructorEarningResource extends Resource
{
    protected static ?string $model = InstructorEarning::class;
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $navigationLabel = 'Instructor Earnings';
    protected static ?string $navigationGroup = 'Revenue';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('period', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('instructor.name')
                    ->label('Instructor')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('period')
                    ->label('Period')
                    ->sortable(),

                Tables\Columns\TextColumn::make('earned_cents')
                    ->label('Earned')
                    ->formatStateUsing(fn (int $state): string => 'EGP ' . number_format($state / 100, 2))
                    ->sortable(),

                Tables\Columns\TextColumn::make('paid_cents')
                    ->label('Paid')
                    ->formatStateUsing(fn (int $state): string => 'EGP ' . number_format($state / 100, 2)),

                Tables\Columns\TextColumn::make('outstanding_cents')
                    ->label('Outstanding')
                    ->badge()
                    ->formatStateUsing(function (int $state): string {
                        if ($state === 0) {
                            return 'Fully Paid';
                        }
                        return 'EGP ' . number_format($state / 100, 2);
                    })
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'success')
                    ->sortable(),

                Tables\Columns\TextColumn::make('calculated_at')
                    ->label('Calculated')
                    ->since()
                    ->sortable(),

                Tables\Columns\TextColumn::make('latest_payout_status')
                    ->label('Payout Status')
                    ->badge()
                    ->state(function (InstructorEarning $record): string {
                        $payout = Payout::where('instructor_id', $record->instructor_id)
                            ->where('period', $record->period)
                            ->latest()
                            ->first();

                        return $payout?->status->value ?? 'not_started';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'paid'         => 'success',
                        'pending'      => 'gray',
                        'processing'   => 'info',
                        'failed'       => 'danger',
                        'unknown'      => 'warning',
                        default        => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'not_started' => 'Not Started',
                        default       => ucfirst($state),
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('period')
                    ->label('Period')
                    ->options(function () {
                        return InstructorEarning::query()
                            ->distinct()
                            ->orderByDesc('period')
                            ->pluck('period', 'period')
                            ->toArray();
                    }),

                Tables\Filters\SelectFilter::make('balance')
                    ->label('Balance')
                    ->options([
                        'outstanding' => 'Has Outstanding Balance',
                        'paid'        => 'Fully Paid',
                    ])
                    ->query(function (Builder $query, array $data) {
                        return match ($data['value'] ?? null) {
                            'outstanding' => $query->where('outstanding_cents', '>', 0),
                            'paid'        => $query->where('outstanding_cents', '=', 0),
                            default       => $query,
                        };
                    }),

                Tables\Filters\SelectFilter::make('payout_status')
                    ->label('Payout Status')
                    ->multiple()
                    ->options(
                        collect(PayoutStatus::cases())
                            ->mapWithKeys(fn ($case) => [$case->value => ucfirst($case->value)])
                            ->toArray()
                    )
                    ->query(function (Builder $query, array $data) {
                        if (empty($data['values'])) {
                            return $query;
                        }

                        return $query->whereHas('instructor.payouts', function (Builder $q) use ($data) {
                            $q->whereIn('status', $data['values'])
                                ->whereColumn('period', 'instructor_earnings.period');
                        });
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('view_payouts')
                    ->label('View Payouts')
                    ->icon('heroicon-o-eye')
                    ->slideOver()
                    ->modalHeading(fn (InstructorEarning $record) => "Payout History — {$record->instructor->name} ({$record->period})")
                    ->modalContent(function (InstructorEarning $record) {
                        $payouts = Payout::where('instructor_id', $record->instructor_id)
                            ->where('period', $record->period)
                            ->orderByDesc('created_at')
                            ->get();

                        return view('filament.modals.payout-history', compact('payouts'));
                    }),

                Tables\Actions\Action::make('trigger_payout')
                    ->label('Trigger Payout')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('primary')
                    ->visible(function (InstructorEarning $record): bool {
                        if ($record->outstanding_cents <= 0) {
                            return false;
                        }

                        $hasActivePayouts = Payout::where('instructor_id', $record->instructor_id)
                            ->where('period', $record->period)
                            ->whereIn('status', ['pending', 'processing'])
                            ->exists();

                        return ! $hasActivePayouts;
                    })
                    ->requiresConfirmation()
                    ->modalDescription('This will create and dispatch a payout job for this instructor.')
                    ->action(function (InstructorEarning $record) {
                        // Safety check: payout already in progress?
                        $existingActive = Payout::where('instructor_id', $record->instructor_id)
                            ->where('period', $record->period)
                            ->whereIn('status', ['pending', 'processing'])
                            ->first();

                        if ($existingActive) {
                            Notification::make()
                                ->title('Payout Already In Progress')
                                ->warning()
                                ->body("A {$existingActive->status->value} payout already exists for this period.")
                                ->send();

                            return;
                        }

                        \DB::transaction(function () use ($record) {
                            $idempotencyKey = "payout_{$record->instructor_id}_{$record->period}";

                            $payout = Payout::firstOrCreate(
                                ['idempotency_key' => $idempotencyKey],
                                [
                                    'instructor_id' => $record->instructor_id,
                                    'amount_cents'  => $record->outstanding_cents,
                                    'status'        => PayoutStatus::Pending,
                                    'period'        => $record->period,
                                ]
                            );

                            if ($payout->wasRecentlyCreated) {
                                PayoutItem::create([
                                    'payout_id'   => $payout->id,
                                    'earning_id'  => $record->id,
                                    'amount_cents'=> $record->outstanding_cents,
                                ]);
                            }

                            ProcessInstructorPayoutJob::dispatch($payout->id)->onQueue('payouts');
                        });

                        Notification::make()
                            ->title('Payout Dispatched')
                            ->success()
                            ->body('The payout job has been queued successfully.')
                            ->send();
                    }),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInstructorEarnings::route('/'),
        ];
    }
}
