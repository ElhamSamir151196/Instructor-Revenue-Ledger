<?php

namespace App\Filament\Widgets;

use App\Models\InstructorEarning;
use App\Models\Subscription;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class EarningsStatsWidget extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $totalOutstanding = InstructorEarning::sum('outstanding_cents');
        $paidThisMonth    = InstructorEarning::where('period', now()->format('Y-m'))->sum('paid_cents');
        $activeSubCount   = Subscription::where('status', 'active')->count();

        return [
            Stat::make(
                'Total Outstanding',
                'EGP ' . number_format($totalOutstanding / 100, 2)
            )
                ->description('Across all instructors and periods')
                ->color('warning')
                ->icon('heroicon-o-exclamation-circle'),

            Stat::make(
                'Total Paid This Month',
                'EGP ' . number_format($paidThisMonth / 100, 2)
            )
                ->description('Period: ' . now()->format('Y-m'))
                ->color('success')
                ->icon('heroicon-o-check-circle'),

            Stat::make(
                'Active Subscriptions',
                number_format($activeSubCount)
            )
                ->description('Currently active students')
                ->color('info')
                ->icon('heroicon-o-users'),
        ];
    }
}
