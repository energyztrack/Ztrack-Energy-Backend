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
                $codes = static::where('employee_code', 'like', 'ZEMP-%')->pluck('employee_code');
                $maxSeq = 0;
                foreach ($codes as $existingCode) {
                    if (preg_match('/^ZEMP-(\d+)$/i', (string) $existingCode, $m)) {
                        $maxSeq = max($maxSeq, (int) $m[1]);
                    }
                }
                $lastId = (int) (static::max('id') ?? 0);
                $next = max($maxSeq, $lastId) + 1;
                do {
                    $candidate = 'ZEMP-' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
                    $next++;
                } while (static::where('employee_code', $candidate)->exists());

                $profile->employee_code = $candidate;
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
