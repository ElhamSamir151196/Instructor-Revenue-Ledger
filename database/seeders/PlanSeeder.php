<?php
namespace Database\Seeders;

use App\Models\Plan;
//use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $plans = [
            ['name' => 'Monthly', 'type' => 'monthly', 'duration_days' => 30, 'price_cents' => 9900, 'instructor_share_pct' => 70],
            ['name' => 'Quarterly', 'type' => 'quarterly', 'duration_days' => 90, 'price_cents' => 24900, 'instructor_share_pct' => 70],
            ['name' => 'Annual', 'type' => 'annual', 'duration_days' => 365, 'price_cents' => 79900, 'instructor_share_pct' => 70],
        ];
        foreach ($plans as $plan) {Plan::firstOrCreate(['name' => $plan['name']], $plan);}
    }
}
