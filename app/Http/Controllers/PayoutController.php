<?php
namespace App\Http\Controllers;

use App\Enums\PayoutStatus;
//use App\Models\Instructor;
use App\Jobs\ProcessInstructorPayoutJob;
use App\Models\InstructorEarning;
use App\Models\Payout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
//use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayoutController extends Controller
{
    // كل الـ payouts مع فلتر اختياري
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'period' => 'nullable|string|regex:/^\d{4}-\d{2}$/',
            'status' => 'nullable|string|in:pending,processing,paid,failed,unknown',
        ]);

        $payouts = Payout::with('instructor')
            ->when($validated['period'] ?? null, fn($q, $p) => $q->where('period', $p))
            ->when($validated['status'] ?? null, fn($q, $s) => $q->where('status', $s))
            ->orderByDesc('created_at')
            ->get()
            ->map(fn($p) => [
                'id'              => $p->id,
                'instructor'      => $p->instructor->name,
                'period'          => $p->period,
                'amount_egp'      => number_format($p->amount_cents / 100, 2),
                'status'          => $p->status->value,
                'idempotency_key' => $p->idempotency_key,
                'provider_ref'    => $p->provider_ref,
                'initiated_at'    => $p->initiated_at?->diffForHumans(),
                'confirmed_at'    => $p->confirmed_at?->diffForHumans(),
            ]);

        return response()->json(['payouts' => $payouts]);
    }

    // trigger payout يدوي لمدرب معين
    public function triggerManual(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'instructor_id' => 'required|exists:instructors,id',
            'period'        => 'required|string|regex:/^\d{4}-\d{2}$/',
        ]);

        $earning = InstructorEarning::where('instructor_id', $validated['instructor_id'])
            ->where('period', $validated['period'])
            ->where('outstanding_cents', '>', 0)
            ->firstOrFail();

        $idempotencyKey = "payout_{$validated['instructor_id']}_{$validated['period']}";

        $existing = Payout::where('idempotency_key', $idempotencyKey)->first();

        if ($existing) {
            if (in_array($existing->status, [PayoutStatus::Paid, PayoutStatus::Processing])) {
                return response()->json([
                    'message' => 'Payout already ' . $existing->status->value,
                    'payout'  => $existing,
                ], 409);
            }
        }

        // ← الحل: عرفي $payout قبل الـ transaction
        $payout = null;

        DB::transaction(function () use ($earning, $idempotencyKey, &$payout) {
            $payout = Payout::firstOrCreate(
                ['idempotency_key' => $idempotencyKey],
                [
                    'instructor_id' => $earning->instructor_id,
                    'amount_cents'  => $earning->outstanding_cents,
                    'status'        => PayoutStatus::Pending,
                    'period'        => $earning->period,
                ]
            );

            if ($payout->wasRecentlyCreated) {
                $payout->payoutItems()->create([
                    'earning_id'   => $earning->id,
                    'amount_cents' => $earning->outstanding_cents,
                ]);
            }
        });

        // ← تأكد إن $payout مش null بعد الـ transaction
        if (! $payout) {
            return response()->json(['message' => 'Failed to create payout'], 500);
        }

        ProcessInstructorPayoutJob::dispatch($payout->id)->onQueue('payouts');

        return response()->json([
            'message'         => 'Payout job dispatched',
            'payout_id'       => $payout->id,
            'idempotency_key' => $idempotencyKey,
        ]);
    }
    // حالة payout معين
    public function show(Payout $payout): JsonResponse
    {
        return response()->json([
            'payout' => [
                'id'           => $payout->id,
                'instructor'   => $payout->instructor->name,
                'period'       => $payout->period,
                'amount_egp'   => number_format($payout->amount_cents / 100, 2),
                'status'       => $payout->status->value,
                'provider_ref' => $payout->provider_ref,
                'metadata'     => $payout->metadata,
                'initiated_at' => $payout->initiated_at?->toDateTimeString(),
                'confirmed_at' => $payout->confirmed_at?->toDateTimeString(),
            ],
        ]);
    }
}
