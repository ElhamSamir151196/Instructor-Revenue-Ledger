<?php

namespace App\Console\Commands;

use App\Exceptions\AlreadyAllocatedException;
use App\Services\RevenueAllocationService;
use Illuminate\Console\Command;

class RevenueAllocateCommand extends Command
{
    /**
     * php artisan revenue:allocate {--period=YYYY-MM}
     *
     * Defaults to the current calendar month.
     */
    protected $signature = 'revenue:allocate
        {--period= : Period in YYYY-MM format. Defaults to current month.}';

    protected $description = 'Allocate subscription revenue to instructors for a given period.';

    // -------------------------------------------------------------------------

    public function handle(RevenueAllocationService $service): int
    {
        $period = $this->option('period') ?? now()->format('Y-m');

        if (! preg_match('/^\d{4}-\d{2}$/', $period)) {
            $this->error("Invalid period format [{$period}]. Expected YYYY-MM.");
            return self::FAILURE;
        }

        $this->info("Allocating revenue for period: {$period}");

        try {
            $service->allocate($period);
            $this->info("Revenue allocation for {$period} completed successfully.");
        } catch (AlreadyAllocatedException $e) {
            $this->warn($e->getMessage());
            $this->warn('To force re-allocation, clear the instructor_earnings rows first.');
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
