<?php
namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Subscription>
 */
class SubscriptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = now()->subDays(15);
        return [
            'user_id'             => User::factory()->student(),
            'plan_id'             => Plan::factory(),
            'status'              => SubscriptionStatus::Active,
            'amount_paid_cents'   => 9900,
            'refund_amount_cents' => null,
            'starts_at'           => $startsAt,
            'ends_at'             => $startsAt->copy()->addDays(30),
            'cancelled_at'        => null,
        ];
    }
    public function cancelled(): static
    {
        return $this->state(fn() => [
            'status'       => SubscriptionStatus::Cancelled,
            'cancelled_at' => now(),
        ]);
    }
    public function refunded(): static
    {
        return $this->state(fn() => [
            'status'              => SubscriptionStatus::Refunded,
            'refund_amount_cents' => 4950,
            'cancelled_at'        => now(),
        ]);
    }
}
