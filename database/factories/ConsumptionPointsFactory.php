<?php
namespace Database\Factories;

use App\Enums\ConsumptionStatus;
use App\Models\Course;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ConsumptionPoints>
 */
class ConsumptionPointsFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscription_id' => Subscription::factory(),
            'course_id'       => Course::factory(),
            'points'          => fake()->numberBetween(1, 100),
            'weight_snapshot' => fake()->numberBetween(20, 100),
            'period'          => now()->format('Y-m'),
            'status'          => ConsumptionStatus::Active,
        ];
    }
}
