<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Instructor;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;

if (! function_exists('makeInstructor')) {
    function makeInstructor(int $weight = 50): array
    {
        $user = User::factory()->instructor()->create();
        $instructor = Instructor::factory()->create(['user_id' => $user->id]);
        $course = Course::factory()->create([
            'instructor_id' => $instructor->id,
            'weight'        => $weight,
            'is_active'     => true,
        ]);

        return compact('instructor', 'course');
    }
}

if (! function_exists('makeStudentSubscribed')) {
    function makeStudentSubscribed(Plan $plan, Course ...$courses): Subscription
    {
        $student = User::factory()->student()->create();

        $subscription = Subscription::factory()->create([
            'user_id'           => $student->id,
            'plan_id'           => $plan->id,
            'status'            => 'active',
            'amount_paid_cents' => $plan->price_cents,
            'starts_at'         => now()->startOfMonth(),
            'ends_at'           => now()->startOfMonth()->addDays($plan->duration_days - 1),
        ]);

        foreach ($courses as $course) {
            Enrollment::factory()->create([
                'user_id'   => $student->id,
                'course_id' => $course->id,
            ]);
        }

        return $subscription;
    }
}
