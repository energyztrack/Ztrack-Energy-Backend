<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EmployeeProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'employee_code',
        'assigned_pincodes',
        'max_daily_visits',
        'designation',
        'department',
        'joining_date',
    ];

    protected $casts = [
        'assigned_pincodes' => 'array',
        'max_daily_visits' => 'integer',
        'joining_date' => 'date',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (EmployeeProfile $profile) {
            if (empty($profile->employee_code)) {
                $last = static::orderBy('id', 'desc')->first();
                $next = $last ? ($last->id + 1) : 1;
                $profile->employee_code = 'ZEMP-' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
