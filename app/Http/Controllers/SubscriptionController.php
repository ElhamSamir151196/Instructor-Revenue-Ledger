<?php
// app/Http/Controllers/SubscriptionController.php

namespace App\Http\Controllers;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => 'required|exists:plans,id',
        ]);

        $plan = Plan::findOrFail($validated['plan_id']);

        $subscription = Subscription::create([
            'user_id'           => $request->user()->id,
            'plan_id'           => $plan->id,
            'status'            => SubscriptionStatus::Active,
            'amount_paid_cents' => $plan->price_cents,
            'starts_at'         => now(),
            'ends_at'           => now()->addDays($plan->duration_days),
        ]);

        return response()->json([
            'message'      => 'Subscription created successfully',
            'subscription' => $subscription,
        ], 201);
    }

    public function show(Request $request, Subscription $subscription): JsonResponse
    {
        // بدل authorize()
        if ($request->user()->id !== $subscription->user_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json([
            'subscription' => $subscription->load('plan', 'consumptionPoints'),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $subscriptions = Subscription::where('user_id', $request->user()->id)
            ->with('plan')
            ->latest()
            ->get();

        return response()->json(['subscriptions' => $subscriptions]);
    }
}
