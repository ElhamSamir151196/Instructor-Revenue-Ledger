<?php

namespace App\DTOs;

/**
 * Immutable result returned by RefundService::processRefund().
 */
readonly class RefundResult
{
    /**
     * @param int      $refundCents          Amount to be returned to the student (in cents).
     * @param string[] $affectedPeriods      YYYY-MM strings for every period whose
     *                                       instructor_earnings were recalculated.
     * @param int      $reversedPointsCount  Total consumption_points rows set to 'reversed'.
     * @param string[] $warnings             Human-readable warnings (e.g. outstanding went negative).
     */
    public function __construct(
        public int   $refundCents,
        public array $affectedPeriods,
        public int   $reversedPointsCount,
        public array $warnings = [],
    ) {}

    /** Convenience: did the refund produce any warnings? */
    public function hasWarnings(): bool
    {
        return count($this->warnings) > 0;
    }
}
