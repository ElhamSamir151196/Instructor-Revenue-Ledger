<?php
namespace App\Models;

use App\Enums\PayoutStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Payout extends Model
{
        use HasFactory;

    protected $fillable = [
        'instructor_id', 'idempotency_key', 'amount_cents', 'status',
        'provider_ref', 'period', 'metadata', 'initiated_at', 'confirmed_at',
    ];
    protected $casts = [
        'status'       => PayoutStatus::class,
        'metadata'     => 'array',
        'initiated_at' => 'datetime',
        'confirmed_at' => 'datetime',
    ];

    public function instructor() { return $this->belongsTo(Instructor::class); }
    public function payoutItems(){ return $this->hasMany(PayoutItem::class); }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', PayoutStatus::Pending);
    }

    public function scopeUnknown(Builder $query): Builder
    {
        return $query->where('status', PayoutStatus::Unknown);
    }
}