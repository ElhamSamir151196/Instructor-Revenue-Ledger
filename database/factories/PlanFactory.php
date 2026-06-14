<?php
namespace Database\Factories;

use App\Enums\PlanType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Plan>
 */
class PlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name'                 => fake()->words(2, true),
            'type'                 => PlanType::Monthly,
            'duration_days'        => 30,
            'price_cents'          => 9900,
            'instructor_share_pct' => 70,
        ];
    }
    public function monthly(): static
    {return $this->state(['type' => PlanType::Monthly, 'duration_days' => 30, 'price_cents' => 9900]);}
    public function quarterly(): static
    {return $this->state(['type' => PlanType::Quarterly, 'duration_days' => 90, 'price_cents' => 24900]);}
    public function annual(): static
    {return $this->state(['type' => PlanType::Annual, 'duration_days' => 365, 'price_cents' => 79900]);}
}
