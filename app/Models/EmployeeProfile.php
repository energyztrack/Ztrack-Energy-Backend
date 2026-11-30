<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EmployeeProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'sub_role',
        'designation',
        'department',
        'assigned_pincodes',
        'max_daily_visits',
        'daily_capacity_kw_limit',
        'preferred_language',
        'emergency_contact',
        'address',
        'vehicle_number',
        'joining_date',
        'notes',
    ];

    protected $casts = [
        'assigned_pincodes' => 'array',
        'max_daily_visits' => 'integer',
        'daily_capacity_kw_limit' => 'decimal:2',
        'joining_date' => 'date',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
