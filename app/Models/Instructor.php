<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Instructor extends Model
{
        use HasFactory;

    protected $fillable = ['user_id', 'name', 'email', 'payment_account'];

    public function user()               { return $this->belongsTo(User::class); }
    public function courses()            { return $this->hasMany(Course::class); }
    public function instructorEarnings() { return $this->hasMany(InstructorEarning::class); }
    public function payouts()            { return $this->hasMany(Payout::class); }
}