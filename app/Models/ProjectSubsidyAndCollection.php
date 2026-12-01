<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProjectSubsidyAndCollection extends Model
{
    use HasFactory;

    public const SUBSIDY_STATUSES = [
        'not_processed',
        'pending',
        'received',
    ];

    public const PORTAL_STAGES = [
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
        'central_app_no',
        'central_subsidy_status',
        'central_portal_stage',
        'central_expected_amount',
        'central_received_amount',
        'central_pending_amount',
        'state_app_no',
        'state_subsidy_status',
        'state_portal_stage',
        'state_expected_amount',
        'state_received_amount',
        'state_pending_amount',
        'collection_remarks',
        'reconciled_by_user_id',
        'reconciled_at',
        'updated_by_user_id',
    ];

    protected $casts = [
        'central_expected_amount' => 'decimal:2',
        'central_received_amount' => 'decimal:2',
        'central_pending_amount' => 'decimal:2',
        'state_expected_amount' => 'decimal:2',
        'state_received_amount' => 'decimal:2',
        'state_pending_amount' => 'decimal:2',
        'reconciled_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::saving(function (self $record) {
            $record->central_pending_amount = max(
                0,
                round((float) $record->central_expected_amount - (float) $record->central_received_amount, 2)
            );
            $record->state_pending_amount = max(
                0,
                round((float) $record->state_expected_amount - (float) $record->state_received_amount, 2)
            );
        });
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function reconciledBy()
    {
        return $this->belongsTo(User::class, 'reconciled_by_user_id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
