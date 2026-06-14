<?php
// app/Http/Controllers/RefundController.php

namespace App\Http\Controllers;

use App\Exceptions\AlreadyRefundedException;
use App\Exceptions\RefundNotEligibleException;
use App\Exceptions\SubscriptionNotActiveException;
use App\Models\Subscription;
use App\Services\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RefundController extends Controller
{
    public function __construct(private RefundService $refundService)
    {}

    public function process(Request $request, Subscription $subscription): JsonResponse
    {
        // بدل authorize()
        if ($request->user()->id !== $subscription->user_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        try {
            $result = $this->refundService->processRefund($subscription);

            return response()->json([
                'message'          => 'Refund processed successfully',
                'refund_cents'     => $result->refundCents,
                'refund_egp'       => number_format($result->refundCents / 100, 2),
                'affected_periods' => $result->affectedPeriods,
                'reversed_points'  => $result->reversedPointsCount,
                'warnings'         => $result->warnings,
            ]);

        } catch (AlreadyRefundedException $e) {
            return response()->json(['message' => 'Subscription already refunded'], 409);

        } catch (RefundNotEligibleException $e) {
            return response()->json(['message' => 'Subscription not eligible for refund'], 422);

        } catch (SubscriptionNotActiveException $e) {
            return response()->json(['message' => 'Subscription is not active'], 422);
        }
    }
}
