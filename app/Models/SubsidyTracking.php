<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SubsidyTracking extends Model
{
    use HasFactory;

    protected $table = 'subsidy_tracking';

    public const STATUSES = [
        'not_started',
        'application_submitted',
        'feasibility_approved',
        'installation_uploaded',
        'inspection_scheduled',
        'inspection_approved',
        'redeemed_claimed',
        'disbursed',
        'rejected',
    ];

    protected $fillable = [
        'project_id',
        'portal_type',
        'portal_name',
        'portal_reference_id',
        'subsidy_amount',
        'current_status',
        'milestones',
        'applied_at',
        'approved_at',
        'disbursed_at',
        'disbursement_utr',
        'remarks',
        'updated_by',
    ];

    protected $casts = [
        'subsidy_amount' => 'decimal:2',
        'milestones' => 'array',
        'applied_at' => 'datetime',
        'approved_at' => 'datetime',
        'disbursed_at' => 'datetime',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
