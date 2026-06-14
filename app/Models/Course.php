<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Course extends Model
{
        use HasFactory;

    protected $fillable = ['instructor_id', 'title', 'weight', 'is_active'];
    protected $casts    = ['is_active' => 'boolean'];

    public function instructor()        { return $this->belongsTo(Instructor::class); }
    public function enrollments()       { return $this->hasMany(Enrollment::class); }
    public function consumptionPoints() { return $this->hasMany(ConsumptionPoints::class); }
}