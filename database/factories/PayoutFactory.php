<?php

namespace Database\Factories;

use App\Enums\PayoutStatus;
use App\Models\Instructor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Payout>
 */
class PayoutFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
{
    $instructorId = Instructor::factory()->create()->id;
    $period       = now()->format('Y-m');
    return [
        'instructor_id'   => $instructorId,
        'idempotency_key' => "payout_{$instructorId}_{$period}",
        'amount_cents'    => fake()->numberBetween(5000, 50000),
        'status'          => PayoutStatus::Pending,
        'provider_ref'    => null,
        'period'          => $period,
        'metadata'        => null,
        'initiated_at'    => null,
        'confirmed_at'    => null,
    ];
}
public function paid(): static    { return $this->state(['status' => PayoutStatus::Paid,    'confirmed_at' => now()]); }
public function failed(): static  { return $this->state(['status' => PayoutStatus::Failed]); }
public function unknown(): static { return $this->state(['status' => PayoutStatus::Unknown]); }
}
