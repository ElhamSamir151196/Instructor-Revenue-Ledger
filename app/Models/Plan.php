<?php
namespace App\Models;

use App\Enums\PlanType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Plan extends Model
{
        use HasFactory;

    protected $fillable = ['name', 'type', 'duration_days', 'price_cents', 'instructor_share_pct'];

    protected $casts = ['type' => PlanType::class];

    public function subscriptions() { return $this->hasMany(Subscription::class); }

    public function instructorPoolCents(int $totalPaidCents): int
    {
        return intdiv($totalPaidCents * $this->instructor_share_pct, 100);
    }
}