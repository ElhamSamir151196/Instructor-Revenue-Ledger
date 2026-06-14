<?php
namespace App\Models;

use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Subscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'plan_id', 'status', 'amount_paid_cents',
        'refund_amount_cents', 'starts_at', 'ends_at', 'cancelled_at',
    ];

    protected $casts = [
        'status'       => SubscriptionStatus::class,
        'starts_at'    => 'datetime', // ← كانت 'date'
        'ends_at'      => 'datetime', // ← كانت 'date'
        'cancelled_at' => 'datetime',
    ];

// وفي الـ method نفسها
    public function proratedRefundCents(): int
    {
        $endsAt   = \Carbon\Carbon::parse($this->ends_at);
        $startsAt = \Carbon\Carbon::parse($this->starts_at);

        $daysRemaining = max(0, (int) $endsAt->diffInDays(now(), false) * -1);
        // أو أبسط:
        $daysRemaining = max(0, (int) now()->diffInDays($endsAt, false));
        $totalDays     = (int) $startsAt->diffInDays($endsAt);

        if ($totalDays === 0) {  return 0; }

        return intdiv($this->amount_paid_cents * $daysRemaining, $totalDays);
    }

    public function user()
    {return $this->belongsTo(User::class);}
    public function plan()
    {return $this->belongsTo(Plan::class);}
    public function consumptionPoints()
    {return $this->hasMany(ConsumptionPoints::class);}

}
