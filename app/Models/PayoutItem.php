<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PayoutItem extends Model
{
        use HasFactory;

    protected $fillable = ['payout_id', 'earning_id', 'amount_cents'];

    public function payout()  { return $this->belongsTo(Payout::class); }
    public function earning() { return $this->belongsTo(InstructorEarning::class, 'earning_id'); }
}