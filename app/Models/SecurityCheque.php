<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SecurityCheque extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'cheque_number',
        'bank_name',
        'account_holder_name',
        'cheque_amount',
        'photo_path',
        'latitude',
        'longitude',
        'captured_by',
        'captured_at',
        'verified_by',
        'verified_at',
        'status',
        'remarks',
    ];

    protected $casts = [
        'cheque_amount' => 'decimal:2',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'captured_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function capturedBy()
    {
        return $this->belongsTo(User::class, 'captured_by');
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
