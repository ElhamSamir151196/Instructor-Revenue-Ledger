<?php
namespace Database\Factories;

use App\Models\Instructor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\InstructorEarning>
 */
class InstructorEarningFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $earned = fake()->numberBetween(5000, 50000);
        return [
            'instructor_id'     => Instructor::factory(),
            'period'            => now()->subMonth()->format('Y-m'),
            'earned_cents'      => $earned,
            'paid_cents'        => 0,
            'outstanding_cents' => $earned,
            'calculated_at'     => now(),
        ];
    }
}
