<?php
// app/Http/Controllers/InstructorEarningController.php

namespace App\Http\Controllers;

use App\Models\Instructor;
use App\Models\InstructorEarning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstructorEarningController extends Controller
{
    // نصيب كل المدربين في بيريود معينة
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'period' => 'nullable|string|regex:/^\d{4}-\d{2}$/',
        ]);

        $period = $validated['period'] ?? now()->format('Y-m');

        $earnings = InstructorEarning::with('instructor')
            ->where('period', $period)
            ->orderByDesc('earned_cents')
            ->get()
            ->map(fn($e) => [
                'instructor'      => $e->instructor->name,
                'period'          => $e->period,
                'earned_egp'      => number_format($e->earned_cents / 100, 2),
                'paid_egp'        => number_format($e->paid_cents / 100, 2),
                'outstanding_egp' => number_format($e->outstanding_cents / 100, 2),
                'calculated_at'   => $e->calculated_at?->diffForHumans(),
            ]);

        return response()->json([
            'period'                => $period,
            'earnings'              => $earnings,
            'total_outstanding_egp' => number_format(
                $earnings->sum(fn($e) => (float) str_replace(',', '', $e['outstanding_egp'])),
                2
            ),
        ]);
    }

    // نصيب مدرب واحد في كل البيريودز
    public function show(Instructor $instructor): JsonResponse
    {
        $earnings = InstructorEarning::where('instructor_id', $instructor->id)
            ->orderByDesc('period')
            ->get()
            ->map(fn($e) => [
                'period'          => $e->period,
                'earned_egp'      => number_format($e->earned_cents / 100, 2),
                'paid_egp'        => number_format($e->paid_cents / 100, 2),
                'outstanding_egp' => number_format($e->outstanding_cents / 100, 2),
                'status'          => $e->outstanding_cents === 0 ? 'fully_paid' : 'outstanding',
            ]);

        return response()->json([
            'instructor' => $instructor->name,
            'earnings'   => $earnings,
        ]);
    }
}
