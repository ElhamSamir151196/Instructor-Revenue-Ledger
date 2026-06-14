<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class InstructorEarning extends Model
{
        use HasFactory;

    protected $fillable = ['instructor_id', 'period', 'earned_cents', 'paid_cents', 'outstanding_cents', 'calculated_at'];
    protected $casts    = ['calculated_at' => 'datetime'];

    public function instructor() { return $this->belongsTo(Instructor::class); }
    public function payoutItems(){ return $this->hasMany(PayoutItem::class, 'earning_id'); }

    public function recalculateOutstanding(): void
    {
        $this->outstanding_cents = $this->earned_cents - $this->paid_cents;
        $this->save();
    }
}