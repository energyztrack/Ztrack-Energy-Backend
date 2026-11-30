<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LeadFollowUp extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'reverted_by',
        'assigned_to',
        'callback_date',
        'remarks',
        'reason',
        'status',
        'resolved_at',
    ];

    protected $casts = [
        'callback_date' => 'date',
        'resolved_at' => 'datetime',
    ];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function revertedBy()
    {
        return $this->belongsTo(User::class, 'reverted_by');
    }

    public function assignedTo()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeDueToday($query)
    {
        return $query->whereDate('callback_date', '<=', now()->toDateString())
            ->whereIn('status', ['pending', 'contacted']);
    }
}
