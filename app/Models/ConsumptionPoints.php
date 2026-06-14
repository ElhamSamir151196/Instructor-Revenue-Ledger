<?php
namespace App\Models;

use App\Enums\ConsumptionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ConsumptionPoints extends Model
{
        use HasFactory;

    protected $fillable = ['subscription_id', 'course_id', 'points', 'weight_snapshot', 'period', 'status'];
    protected $casts    = ['status' => ConsumptionStatus::class];

    public function subscription() { return $this->belongsTo(Subscription::class); }
    public function course()       { return $this->belongsTo(Course::class); }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', ConsumptionStatus::Active);
    }

    public function scopeForPeriod(Builder $query, string $period): Builder
    {
        return $query->where('period', $period);
    }
}